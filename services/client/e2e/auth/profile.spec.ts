import { expect, test } from '../fixtures/auth.fixture';
import { ProfilePage } from '../pages/ProfilePage';

test.describe('Profile display name', () => {
  test('resubmitting hides old field feedback while the request is pending', async ({
    page,
  }) => {
    const profile = new ProfilePage(page);
    await profile.goto();
    await expect(page.locator('html[data-ready]')).toBeAttached();
    const current = await profile.displayNameInput.inputValue();
    const first = page.waitForResponse(
      (response) =>
        response.url().includes('?/updateProfile') &&
        response.request().method() === 'POST',
    );
    await profile.saveDisplayName(current);
    const validated = await first;
    expect(validated.request().isNavigationRequest()).toBe(false);
    expect(validated.headers()['content-type']).toContain('application/json');
    await validated.finished();
    await expect(profile.displayNameError()).toBeVisible();
    await expect(profile.saveProfileButton).toBeEnabled();
    const held = Promise.withResolvers<void>();
    const captured = Promise.withResolvers<void>();
    const handled = Promise.withResolvers<void>();
    let intercepted = false;
    const matches = (url: URL) => url.search === '?/updateProfile';
    await page.route(matches, async (route) => {
      intercepted = true;
      captured.resolve();
      try {
        await held.promise;
        await route.continue();
      } finally {
        handled.resolve();
      }
    });
    try {
      await profile.saveProfileButton.click();
      await captured.promise;
      await expect(profile.saveProfileButton).toBeDisabled();
      await expect(profile.displayNameError()).toBeHidden();
      const completed = page.waitForResponse(
        (response) =>
          response.url().includes('?/updateProfile') &&
          response.request().method() === 'POST',
      );
      held.resolve();
      await (await completed).finished();
      await expect(profile.displayNameError()).toBeVisible();
      await expect(profile.displayNameInput).toHaveValue(current);
      await expect(
        page.locator('[data-sonner-toast]:not([data-removed="true"])'),
      ).toHaveCount(0);
    } finally {
      held.resolve();
      if (intercepted) await handled.promise;
      await page.unroute(matches);
    }
  });

  test('an unchanged display name is a validation failure rather than a successful update', async ({
    page,
  }) => {
    const profile = new ProfilePage(page);
    await profile.goto();
    await expect(page.locator('html[data-ready]')).toBeAttached();
    const current = await profile.displayNameInput.inputValue();
    const response = page.waitForResponse(
      (response) =>
        response.url().includes('?/updateProfile') &&
        response.request().method() === 'POST',
    );
    await profile.saveDisplayName(current);
    expect((await response).status()).toBe(422);
    await expect(profile.displayNameError()).toHaveText(
      'Display name is the same as the current one.',
    );
    await expect(profile.displayNameInput).toHaveValue(current);
  });

  test('shows an inline error for a disallowed character', async ({ page }) => {
    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    await expect(page.locator('html[data-ready]')).toBeAttached();

    const saved = page.waitForResponse(
      (response) =>
        response.url().includes('?/updateProfile') &&
        response.request().method() === 'POST',
    );
    await profilePage.saveDisplayName('bad!name');
    await saved;

    await expect(profilePage.displayNameError()).toHaveText(
      'Display name can only contain letters, numbers, underscores, hyphens, spaces, and periods.',
    );
    await expect(profilePage.displayNameInput).toHaveValue('bad!name');
  });
});

test.describe('Native profile form', () => {
  test.use({ javaScriptEnabled: false });

  test('retains the unchanged name and inline validation without JavaScript', async ({
    page,
  }) => {
    const profile = new ProfilePage(page);
    await profile.goto();
    const current = await profile.displayNameInput.inputValue();
    const response = page.waitForResponse(
      (response) =>
        response.url().includes('?/updateProfile') &&
        response.request().method() === 'POST',
    );
    await profile.saveDisplayName(current);
    expect((await response).status()).toBe(422);
    await expect(profile.displayNameError()).toHaveText(
      'Display name is the same as the current one.',
    );
    await expect(profile.displayNameInput).toHaveValue(current);
  });
});
