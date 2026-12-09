import { expect, test } from '../fixtures/auth.fixture';
import { ProfilePage } from '../pages/ProfilePage';

test.describe('Profile display name', () => {
  test('shows an inline error for a disallowed character', async ({ page }) => {
    const profilePage = new ProfilePage(page);
    await profilePage.goto();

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
