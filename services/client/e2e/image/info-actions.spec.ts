import { expect, test } from '../fixtures/auth.fixture';

test.describe('Image info page actions', () => {
  test('toggles visibility from private to public', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });

    await imageInfoPage.goto(imageId);

    const button = imageInfoPage.visibilityButton;
    await expect(button).toBeVisible();
    await expect(button).toHaveAttribute('aria-label', 'Make public');
    await expect(button).toHaveAttribute('aria-pressed', 'false');

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );

    await imageInfoPage.toggleVisibility(imageId);

    const response = await patchResponse;
    expect(response.ok()).toBe(true);

    await expect(button).toHaveAttribute('aria-label', 'Make private');
    await expect(button).toHaveAttribute('aria-pressed', 'true');

    await page.reload();

    await expect(button).toHaveAttribute('aria-pressed', 'true');
  });

  test('saves a description and persists it across reload', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const description = `Info description ${Date.now()}`;

    await imageInfoPage.goto(imageId);

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );

    await imageInfoPage.saveDescription(description);
    expect((await patchResponse).ok()).toBe(true);

    await page.reload();

    await expect(page.getByText(description)).toBeVisible();
    await expect(imageInfoPage.visibilityButton).toHaveAttribute(
      'aria-pressed',
      'true',
    );
  });

  test('rejects an over-long description with a toast', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });

    await imageInfoPage.goto(imageId);

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );

    await imageInfoPage.saveDescription('d'.repeat(256));
    expect((await patchResponse).ok()).toBe(false);

    await expect(imageInfoPage.toastMessages()).toHaveText([
      'This value is too long. It should have 255 characters or less.',
    ]);

    await page.reload();

    await expect(imageInfoPage.descriptionEditTrigger).toBeVisible();
  });

  test('adds the image to a collection', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const collectionName = `Info Collection ${Date.now()}`;
    await api.content.createCollection({ name: collectionName });
    const imageId = await api.content.uploadImage({ isPublic: false });

    await imageInfoPage.goto(imageId);

    const addResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/api/collection/') &&
        response.url().includes(`/items/${imageId}`) &&
        response.request().method() === 'POST',
    );

    await imageInfoPage.addToCollection(collectionName);
    await addResponse;

    const collectionList = page
      .locator('a')
      .filter({ hasText: collectionName });
    await expect(collectionList.first()).toBeVisible();
  });

  test('deletes the image and redirects away from the info page', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });

    await imageInfoPage.goto(imageId);
    await expect(page).toHaveURL(new RegExp(`/info/${imageId}`));

    await imageInfoPage.deleteImage();

    await expect(page).not.toHaveURL(/\/info\//);
    await expect(page).toHaveURL(/\/history/);
  });
});

test.describe('Image info page license', { tag: '@serial' }, () => {
  test('saves a license alone and keeps the description and visibility', async ({
    api,
    page,
    imageInfoPage,
    settingsApi,
  }) => {
    await settingsApi.set('image', { enableLicensing: true });

    const imageId = await api.content.uploadImage({ isPublic: true });
    const description = `Licensed description ${Date.now()}`;
    await api.content.updateImage(imageId, { description });

    await imageInfoPage.goto(imageId);
    await expect(imageInfoPage.licenseTrigger).toBeVisible();

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );

    await imageInfoPage.selectLicense('CC BY-SA');
    const response = await patchResponse;
    expect(response.ok()).toBe(true);

    await page.reload();

    await expect(imageInfoPage.licenseTrigger).toHaveText('CC BY-SA');
    await expect(page.getByText(description)).toBeVisible();
    await expect(imageInfoPage.visibilityButton).toHaveAttribute(
      'aria-pressed',
      'true',
    );
  });
});
