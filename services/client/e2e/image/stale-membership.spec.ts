import { expect, test } from '@e2e/fixtures/auth.fixture';

test(
  'removing an image already taken out of the collection elsewhere succeeds',
  { tag: '@sc-1226' },
  async ({ api, imageInfoPage, page }) => {
    const name = `Stale ${crypto.randomUUID()}`;
    const imageId = await api.content.uploadImage();
    const collectionId = await api.content.createCollection({ name });
    await api.content.addImageToCollection(collectionId, imageId);

    await imageInfoPage.goto(imageId);
    await expect(imageInfoPage.collectionLink(collectionId)).toBeVisible();
    await imageInfoPage.searchCollections(name);
    const option = imageInfoPage.collectionPickerItem(name);
    await expect(option).toHaveAttribute('aria-pressed', 'true');

    const path = `/api/feeds/${collectionId}/items`;
    const taken = await page.request.delete(path, {
      data: { resourceIds: [imageId] },
    });
    expect(taken.ok()).toBe(true);

    const removal = page.waitForResponse(
      (response) =>
        response.request().method() === 'DELETE' &&
        new URL(response.url()).pathname === path,
    );
    await option.click();
    expect((await removal).status()).toBe(200);

    await expect(option).toHaveAttribute('aria-pressed', 'false');
    await expect(imageInfoPage.collectionLink(collectionId)).toHaveCount(0);
    await expect(imageInfoPage.toastMessages()).toHaveCount(0);
  },
);
