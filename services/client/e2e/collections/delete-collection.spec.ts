import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';
import { initial } from '../helpers/ssr';

function uniqueCollectionName(): string {
  return `e2e-delete-${Date.now()}-${Math.floor(Math.random() * 1e6)}`;
}

async function seedCollection(api: ApiClient, imageCount: number) {
  const collectionId = await api.content.createCollection({
    name: uniqueCollectionName(),
  });

  const imageIds: string[] = [];
  for (let index = 0; index < imageCount; index++) {
    const imageId = await api.content.uploadImage();
    await api.content.addMediaToCollection(collectionId, imageId);
    imageIds.push(imageId);
  }

  return { collectionId, imageIds };
}

async function collectionStatus(
  api: ApiClient,
  collectionId: string,
): Promise<number> {
  const { status } = await api.content.getCollection(collectionId);
  return status;
}

async function imageStatus(api: ApiClient, imageId: string): Promise<number> {
  const { status } = await api.content.getMediaResponse(imageId);
  return status;
}

test.describe('Delete collection', () => {
  for (const mode of ['grid', 'table'] as const) {
    test(`renames and deletes the collection in ${mode} view and keeps its images`, async ({
      api,
      collectionsPage,
      layoutControls,
      page,
    }) => {
      const { collectionId, imageIds } = await seedCollection(api, 2);

      await layoutControls.setSettingCookie(
        'collections',
        JSON.stringify({ viewMode: mode }),
      );
      const main = await initial(page, '/collections', '/api/collections');
      expect(main).toContain(`href="/collection/${collectionId}"`);
      await expect(collectionsPage.heading).toBeVisible();

      const entry =
        mode === 'grid'
          ? collectionsPage.cardFor(collectionId)
          : collectionsPage.rowFor(collectionId);
      await expect(entry).toHaveCount(1);
      const name = uniqueCollectionName();
      await collectionsPage.openEditDialog(collectionId);
      await collectionsPage.submitName(
        collectionsPage.editNameInput,
        name,
        'PATCH',
      );
      await expect(collectionsPage.createDialog).toBeHidden();
      await expect(entry).toContainText(name);

      await collectionsPage.openDeleteConfirmation(collectionId);

      await expect(collectionsPage.deleteMediaSwitch).toHaveAttribute(
        'aria-checked',
        'false',
      );
      await expect(
        page.getByText(
          `Delete all ${imageIds.length} items in this collection`,
        ),
      ).toBeVisible();

      await collectionsPage.confirmDelete();

      await expect(entry).toHaveCount(0);

      await expect.poll(() => collectionStatus(api, collectionId)).toBe(404);

      for (const imageId of imageIds) {
        expect(await imageStatus(api, imageId)).toBe(200);
      }
    });
  }

  test('deletes the collection and its images when delete images is enabled', async ({
    api,
  }) => {
    const { collectionId, imageIds } = await seedCollection(api, 2);

    await api.content.deleteCollection(collectionId, { deleteMedia: true });

    await expect.poll(() => collectionStatus(api, collectionId)).toBe(404);

    for (const imageId of imageIds) {
      await expect.poll(() => imageStatus(api, imageId)).toBe(404);
    }
  });
});
