import type { BrowserContext } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { createSsoProvider, deleteSsoProviders } from '../helpers/ssoProviders';
import { hold, live, visit } from '../helpers/ssr';
import { LoginPage } from '../pages/LoginPage';
import { ProfilePage } from '../pages/ProfilePage';

const NEW_PASSWORD = 'NewE2ePass456!';
const PREFIX = 'e2e-pwd-local-auth';
const TOKEN_PRECISION = 1000;

test.describe('Change password', { tag: '@anonymous' }, () => {
  test.describe.configure({ mode: 'serial' });

  test('rejects a wrong current password and keeps the original usable', async ({
    browser,
  }) => {
    const user = unique('pwd-wrong');
    await provisionUser(user);
    const context = await signInContext(browser, user);
    const page = await context.newPage();

    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    await profilePage.changePassword('WrongPassword123!', NEW_PASSWORD);

    await expect(profilePage.oldPasswordError()).toHaveText(
      'Invalid old password provided.',
    );

    await context.close();

    const loginCheck = await browser.newContext({ storageState: undefined });
    const loginPage = new LoginPage(await loginCheck.newPage());
    await loginPage.login(user.username, user.password);
    await loginPage.page.waitForURL(
      (url) => !url.pathname.startsWith('/profile/login'),
      { timeout: 30000 },
    );
    await loginCheck.close();
  });

  test('changes the password and rotates the valid credentials', async ({
    browser,
  }) => {
    const user = unique('pwd-happy');
    await provisionUser(user);
    const context: BrowserContext = await signInContext(browser, user);
    const page = await context.newPage();

    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    await profilePage.changePassword(user.password, NEW_PASSWORD);

    const toast = await profilePage.waitForToast();
    await expect(toast).toContainText('Password changed successfully');

    await context.close();

    const updated: Account = { ...user, password: NEW_PASSWORD };

    const newContext = await browser.newContext({ storageState: undefined });
    const newLogin = new LoginPage(await newContext.newPage());
    await newLogin.login(updated.username, updated.password);
    await newLogin.page.waitForURL(
      (url) => !url.pathname.startsWith('/profile/login'),
      { timeout: 30000 },
    );
    await newContext.close();

    const staleContext = await browser.newContext({ storageState: undefined });
    const staleLogin = new LoginPage(await staleContext.newPage());
    const response = await staleLogin.login(user.username, user.password);
    await staleLogin.expectRejected(response);
    await staleContext.close();
  });

  test('signs the user out of a second browser', async ({ browser }) => {
    const user = unique('pwd-second');
    await provisionUser(user);
    const context = await signInContext(browser, user);
    const secondContext = await signInContext(browser, user);
    const signedIn = Date.now();

    const secondPage = await secondContext.newPage();
    await secondPage.goto(ProfilePage.URL);
    await expect(secondPage).toHaveURL(ProfilePage.URL);

    const profilePage = new ProfilePage(await context.newPage());
    await profilePage.goto();
    await expect
      .poll(() => Date.now() - signedIn)
      .toBeGreaterThan(TOKEN_PRECISION);
    await profilePage.changePassword(user.password, NEW_PASSWORD);
    await expect(await profilePage.waitForToast()).toContainText(
      'Password changed successfully',
    );

    await expect(async () => {
      await secondPage.goto(ProfilePage.URL);
      expect(new URL(secondPage.url()).pathname).toBe(LoginPage.URL);
    }).toPass({ timeout: 10000 });

    await context.close();
    await secondContext.close();
  });
});

test.describe('Profile forms submitted before hydration', () => {
  test('toasts the saved profile once the page hydrates', async ({
    browser,
  }) => {
    const user = unique('profile-early');
    await provisionUser(user);
    const context = await signInContext(browser, user);
    const page = await context.newPage();
    const profilePage = new ProfilePage(page);

    const release = await hold(page);
    await visit(page, ProfilePage.URL);
    await profilePage.displayNameInput.fill(
      `Early ${user.username.slice(-10)}`,
    );
    const saved = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        response.url().includes('?/updateProfile'),
    );
    await profilePage.displayNameInput.press('Enter');
    expect((await saved).ok()).toBe(true);
    release();

    await live(page);
    await expect(profilePage.toastMessages()).toHaveText([
      'Profile updated successfully',
    ]);

    await context.close();
  });

  test('toasts the changed password once the page hydrates', async ({
    browser,
  }) => {
    const user = unique('pwd-early');
    await provisionUser(user);
    const context = await signInContext(browser, user);
    const page = await context.newPage();
    const profilePage = new ProfilePage(page);

    const release = await hold(page);
    await visit(page, ProfilePage.URL);
    await profilePage.oldPasswordInput.fill(user.password);
    await profilePage.newPasswordInput.fill(NEW_PASSWORD);
    await profilePage.confirmPasswordInput.fill(NEW_PASSWORD);
    const changed = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        response.url().includes('?/changePassword'),
    );
    await profilePage.confirmPasswordInput.press('Enter');
    expect((await changed).ok()).toBe(true);
    release();

    await live(page);
    await expect(profilePage.toastMessages()).toHaveText([
      'Password changed successfully',
    ]);

    await context.close();
  });
});

test.describe(
  'Change password with local auth off',
  { tag: ['@serial', '@anonymous', '@sc-1134'] },
  () => {
    test.afterEach(({ api }) => deleteSsoProviders(api, PREFIX));

    test('the profile keeps its settings and offers no password change', async ({
      browser,
      api,
      settingsApi,
    }) => {
      const user = unique('pwd-sso-only');
      await provisionUser(user);
      const context = await signInContext(browser, user);
      const page = await context.newPage();

      await createSsoProvider(api, PREFIX);
      await settingsApi.set('user', { localAuthEnabled: false });

      const profilePage = new ProfilePage(page);
      await page.goto(ProfilePage.URL);

      await expect(
        page.getByRole('heading', { name: 'Profile Settings' }),
      ).toBeVisible();
      await expect(profilePage.oldPasswordInput).toHaveCount(0);
      await expect(profilePage.newPasswordInput).toHaveCount(0);
      await expect(profilePage.confirmPasswordInput).toHaveCount(0);
      await expect(profilePage.updatePasswordButton).toHaveCount(0);

      await context.close();
    });
  },
);
