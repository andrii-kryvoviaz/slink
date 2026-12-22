import { type Account, unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { logOut, signInContext } from '@e2e/helpers/session';
import { LoginPage } from '@e2e/pages/LoginPage';
import type { BrowserContext, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

test.describe('Logout', () => {
  let member: Account;
  let context: BrowserContext;
  let page: Page;
  let loginPage: LoginPage;

  test.beforeAll(async () => {
    member = unique('logout');
    await provisionUser(member);
  });

  test.beforeEach(async ({ browser }) => {
    context = await signInContext(browser, member);
    page = await context.newPage();
    loginPage = new LoginPage(page);
  });

  test.afterEach(async () => {
    await context?.close();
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
          (await context.cookies()).find(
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

  test('logs out and redirects to login', async () => {
    await page.goto('/');

    await logOut(page);

    await expect(page).toHaveURL(/\/profile\/login/);
  });

  test('clears session and prevents accessing protected pages after logout', async ({
    request,
  }) => {
    await page.goto('/');
    const { value: refreshToken } = (await context.cookies()).find(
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

  test('shows login page after logout with heading visible', async () => {
    await page.goto('/');

    await logOut(page);

    await expect(page).toHaveURL(/\/profile\/login/);
    await expect(
      page.getByRole('heading', { name: 'Welcome back' }),
    ).toBeVisible();
  });

  test('allows re-login after logout', async () => {
    await page.goto('/');

    await logOut(page);

    await expect(page).toHaveURL(/\/profile\/login/);

    await loginPage.login(member.username, member.password);
    await page.waitForURL((url) => !url.pathname.startsWith('/profile/login'));
  });
});
