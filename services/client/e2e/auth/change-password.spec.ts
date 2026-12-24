import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import { container } from '../helpers/container';
import { provisionUser } from '../helpers/provisioning';
import {
  expireToken,
  renewSlowly,
  renewed,
  sessionId,
} from '../helpers/renewal';
import { createSsoProvider, deleteSsoProviders } from '../helpers/ssoProviders';
import { hold, live, visit } from '../helpers/ssr';
import { LayoutControls } from '../pages/LayoutControls';
import { LoginPage } from '../pages/LoginPage';
import { ProfilePage } from '../pages/ProfilePage';

const NEW_PASSWORD = 'NewE2ePass456!';
const PREFIX = 'e2e-pwd-local-auth';

async function settings(page: Page) {
  return (await page.context().cookies())
    .filter(({ name }) => name.startsWith('settings.'))
    .map(({ name, value }) => `${name}=${value}`)
    .sort();
}

test.describe('Change password', { tag: '@anonymous' }, () => {
  test.describe.configure({ mode: 'serial' });

  test('rejects a wrong current password and keeps the original usable', async ({
    browser,
    signIn,
  }) => {
    const user = unique('pwd-wrong');
    await provisionUser(user);
    const page = await signIn(user);

    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    await profilePage.changePassword('WrongPassword123!', NEW_PASSWORD);

    await expect(profilePage.oldPasswordError()).toHaveText(
      'Invalid old password provided.',
    );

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
    signIn,
  }) => {
    const user = unique('pwd-happy');
    await provisionUser(user);
    const page = await signIn(user);

    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    await profilePage.changePassword(user.password, NEW_PASSWORD);

    const toast = await profilePage.waitForToast();
    await expect(toast).toContainText('Password changed successfully');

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

  test('keeps the browser that changed the password signed in', async ({
    signIn,
  }) => {
    const user = unique('pwd-same');
    await provisionUser(user);
    const page = await signIn(user);
    await new LayoutControls(page).setSettingCookie(
      'sidebar',
      encodeURIComponent(JSON.stringify({ expanded: false })),
    );
    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    const before = await settings(page);
    await profilePage.changePassword(user.password, NEW_PASSWORD);
    await expect(await profilePage.waitForToast()).toContainText(
      'Password changed successfully',
    );

    await page.goto('/history');
    await expect(page).toHaveURL('/history');
    await page.goto(ProfilePage.URL);
    await page.reload();
    await expect(page).toHaveURL(ProfilePage.URL);
    await expect(profilePage.oldPasswordInput).toBeVisible();
    expect(await settings(page)).toEqual(before);
  });

  test('signs out a copy of the session cookies', async ({
    browser,
    signIn,
  }) => {
    const user = unique('pwd-copy');
    await provisionUser(user);
    const page = await signIn(user);
    const profilePage = new ProfilePage(page);
    await new LayoutControls(page).setSettingCookie(
      'sidebar',
      encodeURIComponent(JSON.stringify({ expanded: false })),
    );
    await profilePage.goto();
    const before = await settings(page);
    const copied = await sessionId(page);

    const copy = await browser.newContext({ storageState: undefined });
    await copy.addCookies(await page.context().cookies());
    const copyPage = await copy.newPage();
    await copyPage.goto(ProfilePage.URL);
    await expect(copyPage).toHaveURL(ProfilePage.URL);

    await profilePage.changePassword(user.password, NEW_PASSWORD);
    await expect(await profilePage.waitForToast()).toContainText(
      'Password changed successfully',
    );

    for (const path of ['/api/user', '/history']) {
      const late = await copy.request.get(path, { maxRedirects: 0 });

      expect(late.ok(), path).toBe(false);
      expect(late.headers()['set-cookie'], path).toBeUndefined();
    }
    await copyPage.goto(ProfilePage.URL);
    await expect(copyPage).toHaveURL(LoginPage.URL);
    await copy.close();

    await page.goto('/history');
    await expect(page).toHaveURL('/history');
    await page.goto(ProfilePage.URL);
    await expect(profilePage.oldPasswordInput).toBeVisible();
    expect(await sessionId(page)).not.toBe(copied);
    expect(await settings(page)).toEqual(before);
  });

  test('keeps the session renewable after a wrong current password', async ({
    signIn,
  }) => {
    const user = unique('pwd-retry');
    await provisionUser(user);
    const page = await signIn(user);
    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    const id = (await sessionId(page))!;

    await profilePage.changePassword('WrongPassword123!', NEW_PASSWORD);
    await expect(profilePage.oldPasswordError()).toHaveText(
      'Invalid old password provided.',
    );
    expect(container('redis-cli', 'exists', `session:retired:${id}`)).toBe('0');

    expireToken(id);
    const response = await page.request.get('/api/user');
    expect(response.ok()).toBe(true);
    expect(response.headers()['set-cookie']).toContain('refreshToken=');
    expect(renewed(id)).toBe(true);
    expect(await sessionId(page)).toBe(id);

    await profilePage.changePassword(user.password, NEW_PASSWORD);
    await expect(await profilePage.waitForToast()).toContainText(
      'Password changed successfully',
    );
  });

  test('ignores a renewal that answers after the password was changed', async ({
    signIn,
  }) => {
    const user = unique('pwd-late');
    await provisionUser(user);
    const page = await signIn(user);
    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    const id = (await sessionId(page))!;

    const running = await renewSlowly(page, id);
    await profilePage.changePassword(user.password, NEW_PASSWORD);
    await expect(await profilePage.waitForToast()).toContainText(
      'Password changed successfully',
    );

    const late = await running.finish();
    expect(late.statusCode).toBe(200);
    expect(late.headers['set-cookie']).toBeUndefined();
    await page.goto('/history');
    await expect(page).toHaveURL('/history');
  });

  test('signs the user out of a second browser', async ({ signIn }) => {
    const user = unique('pwd-second');
    await provisionUser(user);
    const page = await signIn(user);
    const secondPage = await signIn(user);

    await secondPage.goto(ProfilePage.URL);
    await expect(secondPage).toHaveURL(ProfilePage.URL);

    const profilePage = new ProfilePage(page);
    await profilePage.goto();
    await profilePage.changePassword(user.password, NEW_PASSWORD);
    await expect(await profilePage.waitForToast()).toContainText(
      'Password changed successfully',
    );

    await expect(async () => {
      await secondPage.goto(ProfilePage.URL);
      expect(new URL(secondPage.url()).pathname).toBe(LoginPage.URL);
    }).toPass({ timeout: 10000 });
  });
});

test.describe('Profile forms submitted before hydration', () => {
  test('toasts the saved profile once the page hydrates', async ({
    signIn,
  }) => {
    const user = unique('profile-early');
    await provisionUser(user);
    const page = await signIn(user);
    const profilePage = new ProfilePage(page);

    const { release } = await hold(page);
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
  });

  test('toasts the changed password once the page hydrates', async ({
    signIn,
  }) => {
    const user = unique('pwd-early');
    await provisionUser(user);
    const page = await signIn(user);
    const profilePage = new ProfilePage(page);

    const { release } = await hold(page);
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
  });
});

test.describe(
  'Change password with local auth off',
  { tag: ['@serial', '@anonymous', '@sc-1134'] },
  () => {
    test.afterEach(({ api }) => deleteSsoProviders(api, PREFIX));

    test('the profile keeps its settings and offers no password change', async ({
      signIn,
      api,
      settingsApi,
    }) => {
      const user = unique('pwd-sso-only');
      await provisionUser(user);
      const page = await signIn(user);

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
    });
  },
);
