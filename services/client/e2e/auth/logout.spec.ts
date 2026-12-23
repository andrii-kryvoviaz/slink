import { type Account, unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { logOut } from '@e2e/helpers/session';
import { LoginPage } from '@e2e/pages/LoginPage';
import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

test.describe('Logout', () => {
  let member: Account;
  let page: Page;
  let loginPage: LoginPage;

  test.beforeAll(async () => {
    member = unique('logout');
    await provisionUser(member);
  });

  test.beforeEach(async ({ signIn }) => {
    page = await signIn(member);
    loginPage = new LoginPage(page);
  });

  test('resets local settings when another account signs in', async () => {
    const account = unique('settings');
    await provisionUser(account);
    await page.goto('/history');
    const sidebar = page.locator('[data-slot="sidebar"][data-state]');
    if ((await sidebar.getAttribute('data-state')) === 'expanded') {
      await page.locator('[data-slot="sidebar-trigger"]').click();
    }
    await expect(sidebar).toHaveAttribute('data-state', 'collapsed');
    await expect
      .poll(
        async () =>
          (await page.context().cookies()).find(
            ({ name }) => name === 'settings.sidebar',
          )?.value,
      )
      .toContain('false');
    await page.reload();
    await expect(sidebar).toHaveAttribute('data-state', 'collapsed');

    await logOut(page);
    await expect(page).toHaveURL(/\/profile\/login/);
    await loginPage.login(account.username, account.password);
    await page.waitForURL((url) => !url.pathname.startsWith('/profile/login'));
    await page.goto('/history');
    await expect(sidebar).toHaveAttribute('data-state', 'expanded');
  });

  test('clears session and prevents accessing protected pages after logout', async ({
    request,
  }) => {
    await page.goto('/');
    const { value: refreshToken } = (await page.context().cookies()).find(
      ({ name }) => name === 'refreshToken',
    )!;

    await logOut(page);

    await expect(page).toHaveURL(/\/profile\/login/);

    await page.goto('/profile');
    await expect(page).toHaveURL(/\/profile\/login/);

    const refreshed = await request.post(`${API_URL}/api/auth/refresh`, {
      data: { refresh_token: refreshToken },
    });
    expect(refreshed.status()).toBe(400);
  });
});
