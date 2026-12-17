import type { Route } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { live } from '../helpers/ssr';

test.describe('Upload', () => {
  test('uploads an image and navigates to the image page', async ({
    uploadPage,
    page,
  }) => {
    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.uploadUniqueImage();
    await uploadPage.waitForUploadComplete();

    await expect(page).toHaveURL(/\/info\//);
  });

  test('keeps the progress card until the image page loads', async ({
    uploadPage,
    page,
  }) => {
    const held = Promise.withResolvers<Route>();
    await page.route(
      (url) => /^\/info\/[^/]+\/__data\.json$/.test(url.pathname),
      held.resolve,
      { times: 1 },
    );
    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await uploadPage.uploadUniqueImage();
    const route = await held.promise;

    await expect(
      page.getByText('Upload in progress', { exact: true }),
    ).toBeVisible();
    await expect(uploadPage.heading).toBeHidden();

    await route.continue();
    await uploadPage.waitForUploadComplete();
  });

  test('uploaded image appears in history', async ({ uploadPage, page }) => {
    await uploadPage.goto();
    await uploadPage.uploadUniqueImage();
    await uploadPage.waitForUploadComplete();

    await page.goto('/history');
    await expect(
      page.getByRole('heading', { name: 'Upload History' }),
    ).toBeVisible();
    await expect(page.locator('a[href^="/info/"]').first()).toBeVisible();
  });

  test('Space opens the file chooser on the dropzone', async ({
    uploadPage,
    page,
  }) => {
    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();
    await live(page);

    const chooserPromise = page.waitForEvent('filechooser');
    await uploadPage.dropzone.focus();
    await page.keyboard.press('Space');
    await chooserPromise;
  });
});
