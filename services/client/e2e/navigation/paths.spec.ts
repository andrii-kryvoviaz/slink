import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { CommentSection } from '@e2e/pages/CommentSection';
import type { Page, Request } from '@playwright/test';

const password = 'SharePass123!';
const timing = { request: 15000 } as const;

function sent(page: Page, method: string, pathname: string): Promise<Request> {
  return page.waitForRequest(
    (request) =>
      request.method() === method &&
      new URL(request.url()).pathname === pathname,
    { timeout: timing.request },
  );
}

async function loaded(page: Page, selector: string) {
  await expect
    .poll(() =>
      page
        .locator(selector)
        .first()
        .evaluate((image: HTMLImageElement) => image.naturalWidth),
    )
    .toBeGreaterThan(0);
}

test.describe('Media paths', { tag: '@sc-1226' }, () => {
  test('the explore viewer bookmarks and comments by the media paths', async ({
    actor,
    explorePage,
    page,
  }) => {
    const author = await actor('paths-author');
    const imageId = await author.content.uploadImage({ isPublic: true });
    const content = `First words ${Date.now()}`;
    const updated = `Second words ${Date.now()}`;

    await page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const comments = new CommentSection(page, imageId);
    await comments.waitForLoaded();

    const bookmark = explorePage.viewer
      .locator(`[data-post-id="${imageId}"]`)
      .locator('button[aria-pressed]');
    const bookmarked = sent(page, 'POST', `/api/media/${imageId}/bookmark`);
    await explorePage.toggleBookmark(bookmark, 'true');
    await bookmarked;

    expect((await comments.post(content)).ok()).toBe(true);
    await expect(comments.row(content)).toBeVisible();

    const saved = await comments.edit(content, updated);
    expect(saved.ok()).toBe(true);
    await expect(comments.row(updated)).toBeVisible();

    const removed = await comments.deleteComment(updated);
    expect(removed.ok()).toBe(true);
    await expect(comments.deletedNotice).toBeVisible();
  });

  test('the image page tags and shares by the media paths', async ({
    api,
    mediaInfoPage,
    page,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const { username: name } = unique('tag');
    const tagId = await api.content.createTag(name);

    const shared = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        new URL(response.url()).pathname === `/api/media/${imageId}/shares`,
      { timeout: timing.request },
    );
    await mediaInfoPage.goto(imageId);
    expect((await shared).ok()).toBe(true);

    await mediaInfoPage.searchTags(name);
    const tagged = sent(page, 'POST', `/api/media/${imageId}/tags/${tagId}`);
    await mediaInfoPage.tagPickerItem(name).click();
    await tagged;

    await expect
      .poll(() => api.content.getMediaTagIds(imageId))
      .toContain(tagId);
  });

  test('a collection is created and shows its cover from the collections path', async ({
    api,
    collectionsPage,
    page,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const { username: name } = unique('held');
    const collectionId = await api.content.createCollection({ name });
    await api.content.addMediaToCollection(collectionId, imageId);

    await collectionsPage.goto();
    await loaded(page, `img[src*="/api/collections/${collectionId}/cover"]`);

    const created = sent(page, 'POST', '/api/collections');
    await collectionsPage.createCollection(unique('made').username);
    await created;
  });

  test('an old image link and a media link show the same file', async ({
    api,
    page,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const { fileName } = await api.content.getMediaDetail(imageId);

    const old = await page.request.get(`/image/${fileName}`);
    const current = await page.request.get(`/media/${fileName}`);

    expect(old.status()).toBe(200);
    expect(current.status()).toBe(200);
    expect(current.headers()['content-type']).toBe(
      old.headers()['content-type'],
    );
    expect(current.headers()['access-control-allow-origin']).toBe('*');
    expect((await current.body()).equals(await old.body())).toBe(true);

    await page.goto(`/media/${fileName}`);
    await loaded(page, 'img');
  });

  for (const segment of ['image', 'media'] as const) {
    test(
      `a protected share opened through /${segment} lands on the unlock page`,
      { tag: '@anonymous' },
      async ({ api, page, sharePage }) => {
        const imageId = await api.content.uploadImage({ isPublic: false });
        const { shareId } = await api.shares.createMediaShare(imageId);
        await api.shares.setSharePassword(shareId, password);
        await api.shares.publishShare(shareId);
        const url = `/${segment}/${imageId}.png`;

        await page.goto(url);
        await expect(sharePage.protectedHeading).toBeVisible();

        await sharePage.unlock(password);
        await expect(sharePage.protectedHeading).toBeHidden();

        await expect
          .poll(async () => (await page.request.get(url)).status())
          .toBe(200);
      },
    );
  }
});
