import { type Locator } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { captureListingRequests } from '../helpers/listingRequests';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { beforeMount, inert, initial, live } from '../helpers/ssr';
import { tick } from '../helpers/time';
import { BookmarksPage } from '../pages/BookmarksPage';
import { openers } from '../pages/MediaFeedPage';

const BOOKMARKS_ENDPOINT = '/api/bookmarks';
const limits = { page: 12 } as const;

const SAVED_AT = {
  formattedDate: '2021-06-15 10:00:00',
  timestamp: 1623751200,
};
const UPLOADED_AT = {
  formattedDate: '2013-02-03 10:00:00',
  timestamp: 1359885600,
};
const SAVED_YEAR = '2021';
const UPLOADED_YEAR = '2013';

const savedBadge = (scope: Locator) =>
  scope.getByRole('img', { name: /^Saved on / });

test.describe('Bookmarks saved date', () => {
  test('keeps the bookmark date and image date on page two without reloading', async ({
    browser,
    actor,
  }) => {
    const viewer = unique('saved');
    const api = await provisionUser(viewer);
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    await api.content.bookmarkImage(imageId);
    await tick(api);
    for (let i = 0; i < limits.page; i++) {
      await api.content.bookmarkImage(
        await owner.content.uploadImage({ isPublic: true }),
      );
    }

    await using context = await signInContext(browser, viewer);
    const page = await context.newPage();
    const bookmarksPage = new BookmarksPage(page);
    await initial(page, '/bookmarks');
    await expect(bookmarksPage.feedItems).toHaveCount(limits.page);
    await expect(savedBadge(bookmarksPage.feedItems)).toHaveCount(limits.page);
    await expect(bookmarksPage.cardFor(imageId)).toHaveCount(0);

    await page.route(
      (url) =>
        url.pathname === BOOKMARKS_ENDPOINT && url.searchParams.has('cursor'),
      async (route) => {
        const response = await route.fetch();
        const body = await response.json();
        const [item] = body.data;
        item.createdAt = SAVED_AT;
        item.image.attributes.createdAt = UPLOADED_AT;
        await route.fulfill({ response, json: body });
      },
    );

    await page.getByRole('button', { name: 'Load More' }).click();

    const card = bookmarksPage.cardFor(imageId);
    await expect(card).toBeVisible();
    await expect(card).toContainText(SAVED_YEAR);
    await expect(card).toContainText(UPLOADED_YEAR);

    const cardBadge = savedBadge(card);
    await expect(cardBadge).toHaveCount(1);
    await expect(cardBadge).toHaveAttribute(
      'aria-label',
      new RegExp(`^Saved on .*${SAVED_YEAR}`),
    );
    await expect(cardBadge).toContainText(SAVED_YEAR);
    await expect(cardBadge).not.toContainText(UPLOADED_YEAR);

    const requests = captureListingRequests(page, BOOKMARKS_ENDPOINT);
    await bookmarksPage.switchViewMode('List');

    const row = bookmarksPage.rowFor(imageId);
    await expect(row).toHaveCount(1);

    const rowBadge = savedBadge(row);
    await expect(rowBadge).toHaveCount(1);
    await expect(rowBadge).toHaveAttribute(
      'aria-label',
      new RegExp(`^Saved on .*${SAVED_YEAR}`),
    );
    await expect(rowBadge).toContainText(SAVED_YEAR);
    await bookmarksPage.switchViewMode('Grid');
    await expect(bookmarksPage.listRows).toHaveCount(0);
    await expect(card).toBeVisible();
    expect(requests).toEqual([]);
  });
});

test.describe('Bookmarks unavailable placeholder', () => {
  test('replaces the grid card and removes the bookmark without a reload', async ({
    page,
    bookmarksPage,
    api,
    actor,
  }) => {
    const owner = await actor('owner');
    const unavailableId = await owner.content.uploadImage({ isPublic: true });
    const availableId = await owner.content.uploadImage({ isPublic: true });
    await api.content.bookmarkImage(unavailableId);
    await api.content.bookmarkImage(availableId);
    await owner.content.setMediaVisibility([unavailableId], false);

    const pageErrors: string[] = [];
    page.on('pageerror', (error) => pageErrors.push(error.message));

    await beforeMount(page, '/bookmarks', async () => {
      await inert(page, bookmarksPage.removeUnavailableButton());
    });
    await live(page, bookmarksPage.removeUnavailableButton());
    await expect(bookmarksPage.cardFor(availableId)).toBeVisible();

    await expect(bookmarksPage.unavailableItem()).toHaveCount(1);
    await expect(bookmarksPage.unavailableItem()).toContainText(
      bookmarksPage.unavailableText,
    );
    await expect(bookmarksPage.cardFor(unavailableId)).toHaveCount(0);
    await expect(bookmarksPage.mediaFor(unavailableId)).toHaveCount(0);
    await expect(bookmarksPage.removeUnavailableButton()).toHaveCount(1);

    let navigations = 0;
    page.on('framenavigated', (frame) => {
      if (frame === page.mainFrame()) navigations++;
    });

    const removal = page.waitForResponse(
      (response) =>
        response.request().method() === 'DELETE' &&
        new URL(response.url()).pathname ===
          `/api/image/${unavailableId}/bookmark`,
    );
    await bookmarksPage.removeUnavailableButton().click();

    expect((await removal).ok()).toBe(true);

    await expect(bookmarksPage.unavailableItem()).toHaveCount(0);
    await expect(bookmarksPage.cardFor(availableId)).toBeVisible();
    await expect(bookmarksPage.emptyState()).toHaveCount(0);
    expect(navigations).toBe(0);
    expect(pageErrors).toEqual([]);
  });

  test('sits inside a single list row and removes the bookmark without a reload', async ({
    page,
    bookmarksPage,
    layoutControls,
    api,
    actor,
  }) => {
    const owner = await actor('owner');
    const unavailableId = await owner.content.uploadImage({ isPublic: true });
    const availableId = await owner.content.uploadImage({ isPublic: true });
    await api.content.bookmarkImage(unavailableId);
    await api.content.bookmarkImage(availableId);
    await owner.content.setMediaVisibility([unavailableId], false);

    await layoutControls.setSettingCookie(
      'bookmarks',
      JSON.stringify({ viewMode: 'list' }),
    );

    await initial(page, '/bookmarks');
    await expect(bookmarksPage.rowFor(availableId)).toHaveCount(1);

    await expect(bookmarksPage.unavailableItem()).toHaveCount(1);
    await expect(bookmarksPage.unavailableRow()).toHaveCount(1);
    await expect(bookmarksPage.unavailableRow().locator('li')).toHaveCount(0);
    await expect(bookmarksPage.removeUnavailableButton()).toHaveCount(1);

    let navigations = 0;
    page.on('framenavigated', (frame) => {
      if (frame === page.mainFrame()) navigations++;
    });

    const removal = page.waitForResponse(
      (response) =>
        response.request().method() === 'DELETE' &&
        new URL(response.url()).pathname ===
          `/api/image/${unavailableId}/bookmark`,
    );
    await bookmarksPage.removeUnavailableButton().click();

    expect((await removal).ok()).toBe(true);

    await expect(bookmarksPage.unavailableItem()).toHaveCount(0);
    await expect(bookmarksPage.unavailableRow()).toHaveCount(0);
    await expect(bookmarksPage.rowFor(availableId)).toHaveCount(1);
    expect(navigations).toBe(0);
  });

  test('the viewer skips a full page of unavailable bookmarks', async ({
    browser,
    actor,
  }) => {
    const owner = await actor('owner');
    const account = unique('private-page');
    const reader = await provisionUser(account);
    const bookmark = async () => {
      const id = await owner.content.uploadImage({ isPublic: true });
      await reader.content.bookmarkImage(id);
      return id;
    };
    const last = await bookmark();
    await tick(reader);
    const hidden = [];
    for (let i = 0; i < limits.page; i++) hidden.push(await bookmark());
    await owner.content.setMediaVisibility(hidden, false);
    await tick(reader);
    for (let i = 0; i < limits.page; i++) await bookmark();

    await using context = await signInContext(browser, account);
    const page = await context.newPage();
    const feed = new BookmarksPage(page);
    await initial(page, '/bookmarks');
    await expect(feed.feedItems).toHaveCount(limits.page);
    await openers(page).last().click();
    await expect(feed.viewer).toBeVisible();
    await expect(
      page.getByText(feed.unavailableText, { exact: true }),
    ).toHaveCount(limits.page);
    await expect(feed.viewerNext).toBeEnabled();
    await feed.viewerNext.click();
    await expect.poll(() => feed.currentPost()).toBe(last);
  });

  test('opens the viewer on the clicked item when an unavailable bookmark sits above it', async ({
    bookmarksPage,
    layoutControls,
    api,
    actor,
  }) => {
    const owner = await actor('owner');
    const firstId = await owner.content.uploadImage({ isPublic: true });
    const secondId = await owner.content.uploadImage({ isPublic: true });
    const unavailableId = await owner.content.uploadImage({ isPublic: true });

    for (const id of [firstId, secondId, unavailableId]) {
      await tick(api);
      await api.content.bookmarkImage(id);
    }
    await owner.content.setMediaVisibility([unavailableId], false);

    await layoutControls.setSettingCookie(
      'bookmarks',
      JSON.stringify({ viewMode: 'list' }),
    );

    await bookmarksPage.goto();
    await expect(bookmarksPage.rowFor(secondId)).toHaveCount(1);
    await expect(bookmarksPage.listRows.first()).toContainText(
      bookmarksPage.unavailableText,
    );
    await expect(
      bookmarksPage.listRows.nth(1).locator(`img[src*="${secondId}"]`),
    ).toBeVisible();
    await expect(
      bookmarksPage.listRows.nth(2).locator(`img[src*="${firstId}"]`),
    ).toBeVisible();

    await bookmarksPage.clickUntil(
      bookmarksPage.rowFor(secondId),
      bookmarksPage.viewer,
    );
    expect(bookmarksPage.currentPost()).toBe(secondId);

    await bookmarksPage.nextItem();
    expect(bookmarksPage.currentPost()).toBe(firstId);

    await bookmarksPage.prevItem();
    expect(bookmarksPage.currentPost()).toBe(secondId);

    await bookmarksPage.closeViewer();
    await owner.content.setMediaVisibility([unavailableId], true);
  });
});
