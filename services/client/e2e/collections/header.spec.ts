import { expect, test } from '@e2e/fixtures/auth.fixture';
import { CollectionPage } from '@e2e/pages/CollectionPage';

const viewports = [
  { width: 390, height: 844 },
  { width: 768, height: 1024 },
] as const;

for (const viewport of viewports) {
  test.describe(`Collection header at ${viewport.width} px`, () => {
    test.use({ viewport });

    test('shows the owner every action inside the screen', async ({
      api,
      page,
    }) => {
      const id = await api.content.createCollection({
        name: `Header ${Date.now()}`,
      });
      const image = await api.content.uploadImage({ isPublic: false });
      await api.content.addImageToCollection(id, image);
      const collection = new CollectionPage(page);
      await collection.goto(id);

      const actions = [
        page.getByRole('link', { name: 'Add images', exact: true }),
        collection.publishButton,
        page.getByRole('button', { name: 'Share collection', exact: true }),
        page.getByRole('link', { name: 'Download all', exact: true }),
        page.getByTitle('View preferences', { exact: true }),
      ];

      for (const action of actions) {
        await expect(action).toBeInViewport({ ratio: 1 });
        await action.click({ trial: true });
      }

      await collection.publish(id);
      await expect(collection.unpublishButton).toBeInViewport({ ratio: 1 });
    });
  });
}
