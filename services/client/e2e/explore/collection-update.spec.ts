import { expect, test } from '@e2e/fixtures/auth.fixture';
import { items } from '@e2e/helpers/explore';
import type { Page } from '@playwright/test';

const timing = { feed: 15000 } as const;

type Row = { resource?: { id: string; collection?: { itemCount: number } } };

async function count(page: Page, id: string, itemCount: number) {
  await page.route(
    (url) => url.pathname === items,
    async (route) => {
      const response = await route.fetch();
      const listing: { data: Row[] } = await response.json();
      for (const { resource } of listing.data) {
        if (resource?.id === id && resource.collection) {
          resource.collection.itemCount = itemCount;
        }
      }
      await route.fulfill({ response, json: listing });
    },
  );
}

test.describe(
  'Live updates of a collection on Explore',
  { tag: ['@serial', '@sc-1723'] },
  () => {
    test('a renamed collection keeps an item count above the one of a guest', async ({
      page,
      api,
      explorePage,
      layoutControls,
    }) => {
      const id = await api.content.createCollection({
        name: 'Before the rename',
      });
      const image = await api.content.uploadImage({ isPublic: false });
      await api.content.addImageToCollection(id, image);

      try {
        await api.content.setMediaVisibility([id], true);
        await layoutControls.setSettingCookie(
          'explore',
          JSON.stringify({ viewMode: 'list' }),
        );
        await count(page, id, 2);
        await explorePage.open();
        const row = explorePage.collectionRow(id);
        await expect(row).toContainText('2 items');

        await api.content.renameCollection(id, 'After the rename');

        await expect(row).toContainText('After the rename', {
          timeout: timing.feed,
        });
        await expect(row).toContainText('2 items');
      } finally {
        await api.content.deleteCollection(id, { deleteImages: true });
      }
    });
  },
);
