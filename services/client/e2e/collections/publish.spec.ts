import { expect, test } from '@e2e/fixtures/auth.fixture';
import { SseRecorder, isAdded, isRemoved } from '@e2e/helpers/SseRecorder';
import { type Account, unique } from '@e2e/helpers/accounts';
import type { ApiClient } from '@e2e/helpers/api';
import { topic } from '@e2e/helpers/explore';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';
import { live } from '@e2e/helpers/ssr';
import { CollectionPage } from '@e2e/pages/CollectionPage';
import { openers } from '@e2e/pages/MediaFeedPage';
import type { BrowserContext, Locator } from '@playwright/test';

const limits = { images: 2 } as const;
const timing = { feed: 15000 } as const;

const viewers = [
  { label: 'guest', tag: '@anonymous' },
  { label: 'signed-in viewer', tag: '@authenticated' },
];

async function loaded(image: Locator) {
  await image.scrollIntoViewIfNeeded();
  await expect
    .poll(() => image.evaluate((img: HTMLImageElement) => img.naturalWidth))
    .toBeGreaterThan(0);
}

test.describe(
  'Publishing a collection',
  { tag: ['@serial', '@sc-1723'] },
  () => {
    let account: Account;
    let owner: ApiClient;
    let context: BrowserContext;
    let collection: CollectionPage;
    let id: string;
    let name: string;
    let images: string[];

    test.beforeEach(async ({ browser, settingsApi }) => {
      await settingsApi.set('access', { allowUnauthenticatedAccess: true });
      await settingsApi.set('media', { allowOnlyPublicMedia: false });
      account = unique('publisher');
      owner = await provisionUser(account);
      name = `Published ${Date.now()} set`;
      id = await owner.content.createCollection({ name });
      images = [];
      for (let index = 0; index < limits.images; index++) {
        const image = await owner.content.uploadImage({ isPublic: false });
        await owner.content.addImageToCollection(id, image);
        images.push(image);
      }
      context = await signInContext(browser, account);
      collection = new CollectionPage(await context.newPage());
    });

    test.afterEach(async () => {
      await context?.close();
      await owner?.content.deleteCollection(id, { deleteImages: true });
    });

    for (const viewer of viewers) {
      test(
        `a ${viewer.label} sees the tile come to an open explore page and leave without reload`,
        { tag: viewer.tag },
        async ({ page, explorePage, layoutControls }) => {
          await layoutControls.setSettingCookie(
            'explore',
            JSON.stringify({ viewMode: 'list' }),
          );
          await explorePage.open();
          const stream = new SseRecorder(page);
          await stream.subscribe(topic);
          const loads: string[] = [];
          page.on('load', () => loads.push(page.url()));

          await collection.goto(id);
          await collection.publish(id);

          const added = await stream.waitForEvent(topic, isAdded(id));
          expect(added.resource.type).toBe('collection');
          const row = explorePage.collectionRow(id);
          await expect(row).toBeVisible({ timeout: timing.feed });
          await expect(row).toContainText(name);
          await expect(row).toContainText(
            new RegExp(`(^|\\D)${limits.images} items`),
          );
          await loaded(
            row.locator(`img[src*="/api/collections/${id}/cover"]`).first(),
          );
          await expect(
            row.getByRole('button', { name: /save|bookmark|comment/i }),
          ).toHaveCount(0);

          await collection.page.reload();
          await collection.unpublish(id);

          await stream.waitForEvent(topic, isRemoved(id));
          await expect(row).toHaveCount(0);
          expect(loads).toEqual([]);
        },
      );

      test(
        `a ${viewer.label} opens the whole collection from its tile until it is unpublished`,
        { tag: viewer.tag },
        async ({ page, explorePage, layoutControls }) => {
          await owner.content.setMediaVisibility([id], true);
          await layoutControls.setSettingCookie(
            'explore',
            JSON.stringify({ viewMode: 'grid' }),
          );
          await explorePage.goto();
          const tile = explorePage.collectionLink(id);
          await expect(tile).toBeVisible();
          await loaded(
            page
              .locator(`main img[src*="/api/collections/${id}/cover"]`)
              .first(),
          );

          await tile.click();
          await page.waitForURL(`**/collection/${id}`);
          const opened = new CollectionPage(page);
          await expect(opened.heading(name)).toBeVisible();
          await expect(openers(page)).toHaveCount(limits.images);
          for (const image of images) {
            await loaded(page.locator(`main img[src*="${image}"]`).first());
          }

          await owner.content.setMediaVisibility([id], false);
          await page.reload();
          await expect(opened.unavailable).toBeVisible();
          await expect(opened.heading(name)).toHaveCount(0);
          await expect(openers(page)).toHaveCount(0);
        },
      );
    }

    test('another user opens a published collection and gets no control to publish it', async ({
      browser,
    }) => {
      const visitor = unique('visitor');
      await provisionUser(visitor);
      await owner.content.setMediaVisibility([id], true);
      const visit = await signInContext(browser, visitor);

      try {
        const opened = new CollectionPage(await visit.newPage());
        await opened.goto(id);
        await expect(opened.heading(name)).toBeVisible();
        await expect(openers(opened.page)).toHaveCount(limits.images);
        await expect(opened.publishButton).toHaveCount(0);
        await expect(opened.unpublishButton).toHaveCount(0);
      } finally {
        await visit.close();
      }
    });

    test('an owner makes a collection private that was made private elsewhere', async () => {
      await owner.content.setMediaVisibility([id], true);
      await collection.goto(id);
      await expect(collection.unpublishButton).toBeVisible();
      await live(collection.page, collection.unpublishButton);
      await owner.content.setMediaVisibility([id], false);

      await collection.unpublishButton.click();

      await expect(collection.publishButton).toBeVisible();
      await expect(
        collection.page.getByText('Resource not found', { exact: true }),
      ).toHaveCount(0);
      await collection.publish(id);
      expect((await owner.content.getCollection(id)).data).toMatchObject({
        data: { isPublic: true },
      });
    });

    test('an owner unpublishes a collection while only public images are allowed', async ({
      settingsApi,
      api,
    }) => {
      await owner.content.setMediaVisibility([id], true);
      await settingsApi.set('media', { allowOnlyPublicMedia: true });
      expect((await api.content.getCollection(id)).status).toBe(200);

      await collection.goto(id);
      await collection.unpublish(id);

      expect((await api.content.getCollection(id)).status).toBe(404);
      await collection.page.reload();
      await expect(collection.publishButton).toBeVisible();
    });
  },
);
