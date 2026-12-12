import type { Browser, Page, Response } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { tick } from '../helpers/time';
import { ExplorePage } from '../pages/ExplorePage';
import { NotificationsPage } from '../pages/NotificationsPage';

const UNKNOWN_IMAGE_ID = '00000000-0000-0000-0000-000000000000';
const UNHANDLED_ERROR = /uncaught|unhandled/i;
const limits = { page: 12 } as const;

interface BookmarkedImage {
  owner: Account;
  imageId: string;
}

async function seedBookmarkedImage(
  readerApi: ApiClient,
): Promise<BookmarkedImage & { ownerApi: ApiClient }> {
  const owner = unique('notif-owner');
  const ownerApi = await provisionUser(owner);

  const imageId = await ownerApi.content.uploadImage({ isPublic: true });
  await readerApi.content.bookmarkImage(imageId);

  return { owner, ownerApi, imageId };
}

async function seedOwnedNonPublicImage(
  readerApi: ApiClient,
): Promise<BookmarkedImage> {
  const { owner, ownerApi, imageId } = await seedBookmarkedImage(readerApi);
  await ownerApi.content.setMediaVisibility([imageId], false);

  return { owner, imageId };
}

async function pauseUpdates(page: Page) {
  await page.route(
    (url) =>
      url.pathname === '/sse' &&
      url.searchParams.get('topic') === 'public-feed',
    (route) => route.fulfill({ status: 204 }),
  );
}

function isPublicImageRequest(response: Response, imageId: string): boolean {
  return new URL(response.url()).pathname.endsWith(`/image/${imageId}/public`);
}

async function withSignedInPage(
  browser: Browser,
  account: Account,
  run: (page: Page) => Promise<void>,
) {
  const context = await signInContext(browser, account);

  try {
    await run(await context.newPage());
  } finally {
    await context.close();
  }
}

function collectPageErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  page.on('console', (message) => {
    if (message.type() === 'error' && UNHANDLED_ERROR.test(message.text())) {
      errors.push(message.text());
    }
  });

  return errors;
}

async function openFromBookmarkNotification(page: Page) {
  const notificationsPage = new NotificationsPage(page);
  await notificationsPage.goto();

  const entry = notificationsPage.entryByText(/bookmarked/);
  await expect(entry).toBeVisible();
  await notificationsPage.entrySentence(entry).click();
  await expect(page).toHaveURL(/\/notifications$/);
  await notificationsPage.openPostButton(entry).click();
}

async function expectViewerShows(page: Page, imageId: string) {
  const explorePage = new ExplorePage(page);

  await expect(page).toHaveURL(new RegExp(`/explore\\?post=${imageId}`));
  await expect(explorePage.viewer).toBeVisible();
  await expect(
    explorePage.viewer.locator(`img[src*="${imageId}"]`).first(),
  ).toBeVisible();
  await expect(page).toHaveURL(new RegExp(`post=${imageId}`));
}

async function expectCleanExploreFallback(page: Page, errors: string[]) {
  const explorePage = new ExplorePage(page);

  await expect
    .poll(() => {
      const url = new URL(page.url());
      return (
        url.pathname === ExplorePage.URL &&
        !url.searchParams.has('post') &&
        !url.searchParams.has('comment')
      );
    })
    .toBe(true);
  await expect(explorePage.viewer).toHaveCount(0);
  await expect(explorePage.searchInput.first()).toBeVisible();
  expect(errors).toEqual([]);
}

test.describe('Notifications open post', () => {
  test.describe.configure({ mode: 'default' });
  let nonPublic: BookmarkedImage;
  let offFirstPage: BookmarkedImage;
  let reopened: BookmarkedImage;
  let visitor: Account;

  test.beforeAll(async () => {
    const readerApi = await provisionUser(unique('notif-reader'));
    nonPublic = await seedOwnedNonPublicImage(readerApi);
    offFirstPage = await seedBookmarkedImage(readerApi);
    reopened = await seedBookmarkedImage(readerApi);
    await tick(readerApi);
    for (let index = 0; index < limits.page; index++) {
      await readerApi.content.uploadImage({ isPublic: true });
    }
    const first = await readerApi.content.publicIds(limits.page);
    expect(first).toHaveLength(limits.page);
    expect(first).not.toContain(offFirstPage.imageId);
    expect(first).not.toContain(reopened.imageId);

    visitor = unique('notif-visitor');
    await provisionUser(visitor);
  });

  test("falls back to explore when the owner's non-public image is opened from a notification", async ({
    browser,
  }) => {
    const { owner, imageId } = nonPublic;

    await withSignedInPage(browser, owner, async (page) => {
      const errors = collectPageErrors(page);
      const fetched = page.waitForResponse((response) =>
        isPublicImageRequest(response, imageId),
      );

      await openFromBookmarkNotification(page);

      expect((await fetched).status()).toBe(404);
      await expectCleanExploreFallback(page, errors);
    });
  });

  test('opens a public image outside the first explore page', async ({
    browser,
  }) => {
    const { owner, imageId } = offFirstPage;

    await withSignedInPage(browser, owner, async (page) => {
      const explorePage = new ExplorePage(page);
      await pauseUpdates(page);
      await explorePage.goto();
      await expect(explorePage.feedItems.first()).toBeVisible();
      await expect(explorePage.cardFor(imageId)).toHaveCount(0);

      await openFromBookmarkNotification(page);

      await expectViewerShows(page, imageId);
    });
  });

  test('reopens a standalone post from the notification after closing it', async ({
    browser,
  }) => {
    const { owner, imageId } = reopened;

    await withSignedInPage(browser, owner, async (page) => {
      const explorePage = new ExplorePage(page);
      await pauseUpdates(page);

      await openFromBookmarkNotification(page);
      await expectViewerShows(page, imageId);

      await explorePage.closeViewer();
      await expect
        .poll(() => new URL(page.url()).searchParams.has('post'))
        .toBe(false);

      await openFromBookmarkNotification(page);
      await expectViewerShows(page, imageId);
    });
  });

  test('clears the url without errors when the post cannot be opened', async ({
    browser,
  }) => {
    const { imageId } = nonPublic;

    await withSignedInPage(browser, visitor, async (page) => {
      const errors = collectPageErrors(page);
      const fetched = page.waitForResponse((response) =>
        isPublicImageRequest(response, imageId),
      );

      await page.goto(`/explore?post=${imageId}&comment=abc`);

      expect((await fetched).status()).toBe(404);
      await expectCleanExploreFallback(page, errors);
    });
  });

  async function failedPost(page: Page) {
    const { imageId } = offFirstPage;
    await pauseUpdates(page);
    const url = `/explore?post=${imageId}&comment=abc`;
    await page.route(
      `/api/image/${imageId}/public`,
      (route) => route.fulfill({ status: 503, json: {} }),
      { times: 1 },
    );
    await page.goto(url);
    const retry = page.getByRole('button', { name: 'Retry' });
    await expect(retry).toBeVisible();
    await expect(page).toHaveURL(url);
    return { imageId, retry, url };
  }

  test('keeps a temporary post failure in the URL until an explicit retry', async ({
    browser,
  }) => {
    await withSignedInPage(browser, visitor, async (page) => {
      const { imageId, retry, url } = await failedPost(page);
      await retry.click();
      await expectViewerShows(page, imageId);
      await expect(page).toHaveURL(url);
      await expect(retry).toBeHidden();
    });
  });

  test('clears a failed post when navigating back to Explore', async ({
    browser,
  }) => {
    await withSignedInPage(browser, visitor, async (page) => {
      const { retry } = await failedPost(page);
      const origin = await page.evaluate(() => performance.timeOrigin);
      await page.getByRole('link', { name: 'Explore', exact: true }).click();
      await expect(page).toHaveURL('/explore');
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
      await expect(retry).toBeHidden();
      await expect(page.getByRole('alert')).toBeHidden();
    });
  });

  test('clears the url without errors when the post does not exist', async ({
    browser,
  }) => {
    await withSignedInPage(browser, visitor, async (page) => {
      const errors = collectPageErrors(page);
      const fetched = page.waitForResponse((response) =>
        isPublicImageRequest(response, UNKNOWN_IMAGE_ID),
      );

      await page.goto(`/explore?post=${UNKNOWN_IMAGE_ID}&comment=x`);

      expect((await fetched).status()).toBe(404);
      await expectCleanExploreFallback(page, errors);
    });
  });
});
