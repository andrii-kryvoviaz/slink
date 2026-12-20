import { expect, test } from '@e2e/fixtures/auth.fixture';
import { createUniquePng } from '@e2e/helpers/uniqueImage';

test(
  'a late logo upload preserves a newer URL entered by the administrator',
  { tag: '@serial' },
  async ({ page }) => {
    await page.goto('/admin/settings/customization');
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    const field = page.locator('input[name="customizationLogoUrl"]');
    const form = page.locator('form').filter({ has: field });
    const release = Promise.withResolvers<void>();
    const started = Promise.withResolvers<void>();
    await page.route('**/api/settings/customization/logo', async (route) => {
      const response = await route.fetch();
      expect(response.ok()).toBe(true);
      started.resolve();
      await release.promise;
      await route.fulfill({ response });
    });
    try {
      const completed = page.waitForResponse(
        (response) =>
          response.url().includes('/api/settings/customization/logo') &&
          response.request().method() === 'POST',
      );
      const image = createUniquePng();
      await form
        .locator('input[type="file"]')
        .setInputFiles({ ...image, mimeType: 'image/png' });
      await started.promise;
      const value = 'https://example.com/newer-logo.svg';
      await field.fill(value);
      release.resolve();
      await completed;
      await expect(
        form.getByRole('button', { name: 'Upload', exact: true }),
      ).toBeEnabled();
      await expect(field).toHaveValue(value);
    } finally {
      release.resolve();
    }
  },
);
