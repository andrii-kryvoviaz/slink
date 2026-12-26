import { expect, test } from '@e2e/fixtures/auth.fixture';
import { createUniquePng } from '@e2e/helpers/uniqueImage';

test(
  'a late logo upload preserves a newer URL entered by the administrator',
  { tag: '@serial' },
  async ({ page, hold }) => {
    await page.goto('/admin/settings/customization');
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    const field = page.locator('input[name="customizationLogoUrl"]');
    const form = page.locator('form').filter({ has: field });
    const upload = await hold('**/api/settings/customization/logo', 'POST', {
      fetched: true,
    });
    const completed = page.waitForResponse(
      (response) =>
        response.url().includes('/api/settings/customization/logo') &&
        response.request().method() === 'POST',
    );
    const image = createUniquePng();
    await form
      .locator('input[type="file"]')
      .setInputFiles({ ...image, mimeType: 'image/png' });
    await upload.started;
    const value = 'https://example.com/newer-logo.svg';
    await field.fill(value);
    upload.release();
    expect((await completed).ok()).toBe(true);
    await expect(
      form.getByRole('button', { name: 'Upload', exact: true }),
    ).toBeEnabled();
    await expect(field).toHaveValue(value);
  },
);
