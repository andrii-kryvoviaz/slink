import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ApiClient } from '@e2e/helpers/api';
import { resolveBaseURL } from '@e2e/helpers/session';
import { MediaFeedPage } from '@e2e/pages/MediaFeedPage';
import type { Page } from '@playwright/test';

const limits = { page: 2, images: 3 } as const;
const timing = { fetch: 10000 } as const;

async function open(
  page: Page,
  url: string,
  imageId: string,
  path = `/api/media/${imageId}`,
) {
  const media = new MediaFeedPage(page);
  const fetched = page.waitForResponse(
    (response) => new URL(response.url()).pathname === path,
    { timeout: timing.fetch },
  );
  await page.goto(url);

  expect((await fetched).status()).toBe(200);
  await expect(
    media.viewer.locator(`img[src*="${imageId}"]`).first(),
  ).toBeVisible();
  expect(media.currentPost()).toBe(imageId);
  return media.viewer.locator(`[data-post-id="${imageId}"]`);
}

async function fill(api: ApiClient, page: Page) {
  await page.context().addCookies([
    {
      name: 'settings.collections',
      value: JSON.stringify({
        viewMode: 'grid',
        pageSize: limits.page,
        loadStrategy: 'load_more',
      }),
      url: resolveBaseURL(),
    },
  ]);
  const collectionId = await api.content.createCollection({
    name: `Standalone ${Date.now()}`,
  });
  const images: string[] = [];
  for (let index = 0; index < limits.images; index++) {
    const image = await api.content.uploadImage({ isPublic: false });
    await api.content.addMediaToCollection(collectionId, image);
    images.push(image);
  }
  return { collectionId, oldest: images[0] };
}

test.describe('Standalone post', { tag: '@sc-1223' }, () => {
  test('opens a private image that is not in the loaded collection page', async ({
    api,
    page,
  }) => {
    const { collectionId, oldest } = await fill(api, page);
    const description = `Standalone description ${Date.now()}`;
    await api.content.updateMedia(oldest, { description });

    const post = await open(
      page,
      `/collection/${collectionId}?post=${oldest}`,
      oldest,
      `/api/feeds/${collectionId}/items/${oldest}`,
    );

    await expect(post.getByText(description, { exact: true })).toBeVisible();
  });

  test(
    'opens a private image that is not in the loaded page of a shared collection for a guest',
    { tag: '@anonymous' },
    async ({ api, page }) => {
      const { collectionId, oldest } = await fill(api, page);
      await api.shares.publishCollectionShare(collectionId);

      await open(
        page,
        `/collection/${collectionId}?post=${oldest}`,
        oldest,
        `/api/feeds/${collectionId}/items/${oldest}`,
      );
    },
  );

  test('opens an image that is not bookmarked from the bookmarks page and saves it', async ({
    actor,
    page,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });

    const post = await open(page, `/bookmarks?post=${imageId}`, imageId);
    const bookmark = post.locator('button[aria-pressed]');
    await expect(bookmark).toHaveAttribute('aria-pressed', 'false');
    const saved = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        new URL(response.url()).pathname === `/api/media/${imageId}/bookmark`,
      { timeout: timing.fetch },
    );
    await bookmark.click();

    expect((await saved).ok()).toBe(true);
    await expect(bookmark).toHaveAttribute('aria-pressed', 'true');
  });
});
