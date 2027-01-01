import { expect, test } from '@e2e/fixtures/auth.fixture';
import { CollectionPage } from '@e2e/pages/CollectionPage';
import { openers } from '@e2e/pages/MediaFeedPage';
import type { Locator, Page } from '@playwright/test';

const payload = `<img src=x onerror="document.title = 'injected'">`;

async function expectInert(page: Page, scope: Locator, text: string) {
  await expect(scope).toContainText(text);
  await expect(page.locator('img[src="x"]')).toHaveCount(0);
  await expect(page).not.toHaveTitle('injected');
}

test(
  'markup in image, collection and comment texts is shown as text on Explore and the collection page',
  { tag: '@serial' },
  async ({ actor, api, page, explorePage }) => {
    const owner = await actor('owner');
    const suffix = crypto.randomUUID();
    const texts = {
      image: `${payload} image ${suffix}`,
      name: `${payload} ${suffix.slice(0, 8)}`,
      collection: `${payload} collection ${suffix}`,
      comment: `${payload} comment ${suffix}`,
    };
    const image = await owner.content.uploadImage({ isPublic: true });
    await owner.content.updateMedia(image, { description: texts.image });
    await api.content.createComment(image, texts.comment);
    const collection = await owner.content.createCollection({
      name: texts.name,
      description: texts.collection,
    });
    await owner.content.addMediaToCollection(collection, image);
    await owner.content.setMediaVisibility([collection], true);
    const { displayName } = (await owner.users.getMe()).data;

    try {
      await page.goto(
        `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
      );
      const main = page.locator('main').first();
      await expectInert(page, explorePage.cardFor(image), texts.image);
      await expect(explorePage.collectionLink(collection)).toBeVisible();
      await expectInert(page, main, texts.name);

      await explorePage.switchViewMode('List');
      await expectInert(page, explorePage.rowFor(image), texts.image);
      await expectInert(
        page,
        explorePage.collectionRow(collection),
        texts.name,
      );

      await openers(explorePage.rowFor(image)).click();
      await expectInert(page, explorePage.viewer, texts.image);
      await expectInert(page, explorePage.viewer, texts.comment);

      const shown = new CollectionPage(page);
      await shown.goto(collection);
      await expect(shown.heading(texts.name)).toBeVisible();
      await expectInert(page, main, texts.collection);
      await expectInert(page, main, texts.image);
    } finally {
      await owner.content.deleteCollection(collection);
    }
  },
);
