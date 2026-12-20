import { expect, test } from '@e2e/fixtures/auth.fixture';

test(
  'each settings category stays pending until its own overlapping save completes',
  { tag: '@serial' },
  async ({ page }) => {
    const gates = {
      access: Promise.withResolvers<void>(),
      user: Promise.withResolvers<void>(),
    };
    const started = {
      access: Promise.withResolvers<void>(),
      user: Promise.withResolvers<void>(),
    };
    await page.route('**/api/settings', async (route) => {
      if (route.request().method() !== 'POST') return route.fallback();
      const body: { category?: string } = route.request().postDataJSON();
      if (body.category !== 'access' && body.category !== 'user')
        return route.fallback();
      started[body.category].resolve();
      await gates[body.category].promise;
      await route.continue();
    });
    try {
      await page.goto('/admin/settings/security');
      await expect(page.locator('html')).toHaveAttribute('data-ready', '');
      const access = page
        .locator('form')
        .filter({ has: page.locator('[name="accessAllowGuestUploads"]') });
      const user = page
        .locator('form')
        .filter({ has: page.locator('[name="localAuthEnabled"]') });
      const saveAccess = access.getByRole('button', {
        name: 'Save Changes',
        exact: true,
      });
      const saveUser = user.getByRole('button', {
        name: 'Save Changes',
        exact: true,
      });
      await saveAccess.click();
      await started.access.promise;
      await expect(saveAccess).toBeDisabled();
      await saveUser.click();
      await started.user.promise;
      await expect(saveAccess).toBeDisabled();
      await expect(saveUser).toBeDisabled();
      const saved = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === '/api/settings' &&
          response.request().method() === 'POST' &&
          response.request().postDataJSON().category === 'user',
      );
      gates.user.resolve();
      expect((await saved).ok()).toBe(true);
      await expect(saveUser).toBeEnabled();
      await expect(saveAccess).toBeDisabled();
      gates.access.resolve();
      await expect(saveAccess).toBeEnabled();
    } finally {
      gates.access.resolve();
      gates.user.resolve();
    }
  },
);
