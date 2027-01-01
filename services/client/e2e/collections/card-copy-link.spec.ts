import { expect, test } from '../fixtures/auth.fixture';
import { beforeMount, inert, live } from '../helpers/ssr';

test.use({
  permissions: ['clipboard-read', 'clipboard-write'],
});

test.describe('Collection card copy link', () => {
  test('lets the owner copy a share link from an owned collection image', async ({
    api,
    page,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const collectionId = await api.content.createCollection({
      name: `E2E Copy ${Date.now()}`,
    });
    await api.content.addMediaToCollection(collectionId, imageId);

    const card = page.locator('main [data-slot="media-card"]').filter({
      has: page.locator(`img[src*="${imageId}"]`),
    });
    const copyButton = card.getByRole('button', {
      name: 'Copy link',
      exact: true,
    });
    const format = card.getByRole('button', { name: 'Copy link options' });
    const menu = card.getByRole('button', { name: 'Collection item actions' });
    await beforeMount(page, `/collection/${collectionId}`, async () => {
      await expect(card).toBeVisible();
      await inert(page, copyButton, format, menu);
    });
    await card.hover();
    await expect(copyButton).toBeVisible();
    await live(page, copyButton, format, menu);

    const shared = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        response.url().includes(`/api/media/${imageId}/shares`) &&
        response.ok(),
    );
    const published = page.waitForResponse(
      (response) =>
        response.request().method() === 'PUT' &&
        response.url().includes('/api/share/') &&
        response.url().endsWith('/publish') &&
        response.ok(),
    );

    await copyButton.click();
    const { shareUrl } = await (await shared).json();
    await published;
    await expect(page.getByRole('dialog')).toBeHidden();

    await expect
      .poll(() => page.evaluate(() => navigator.clipboard.readText()))
      .toContain(shareUrl);
  });

  test(
    'creates a collection share from the collection page',
    { tag: '@sc-1223' },
    async ({ api, page }) => {
      const imageId = await api.content.uploadImage({ isPublic: false });
      const collectionId = await api.content.createCollection({
        name: `E2E Share ${Date.now()}`,
      });
      await api.content.addMediaToCollection(collectionId, imageId);
      const share = page.getByTitle('Share this collection');
      await page.goto(`/collection/${collectionId}`);
      await live(page, share);

      const shared = page.waitForResponse(
        (response) =>
          response.request().method() === 'POST' &&
          new URL(response.url()).pathname ===
            `/api/collections/${collectionId}/shares`,
      );
      await share.click();
      await page.getByRole('button', { name: 'Create share link' }).click();

      expect((await shared).ok()).toBe(true);
    },
  );
});
