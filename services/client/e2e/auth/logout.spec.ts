import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';

import { expect, test } from '../fixtures/auth.fixture';

test.describe('Logout', { tag: '@anonymous' }, () => {
  test.describe.configure({ mode: 'serial' });

  test('resets local settings when another account signs in', async ({
    page,
    loginPage,
  }) => {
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

    await page.evaluate(() => {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = '/profile/logout';
      document.body.appendChild(form);
      form.requestSubmit();
    });
    await expect(page).toHaveURL(/\/profile\/login/);
    await loginPage.login(account.username, account.password);
    await page.waitForURL((url) => !url.pathname.startsWith('/profile/login'));
    await page.goto('/history');
    await expect(sidebar).toHaveAttribute('data-state', 'expanded');
  });

  test.beforeEach(async ({ loginPage, testUser, page }) => {
    await loginPage.login(testUser.username, testUser.password);
    await page.waitForURL((url) => !url.pathname.startsWith('/profile/login'), {
      timeout: 30000,
    });
  });

  test('logs out and redirects to login', async ({ page }) => {
    await page.goto('/');

    await page.evaluate(() => {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = '/profile/logout';
      document.body.appendChild(form);
      form.requestSubmit();
    });

    await expect(page).toHaveURL(/\/profile\/login/);
  });

  test('clears session and prevents accessing protected pages after logout', async ({
    page,
  }) => {
    await page.goto('/');

    await page.evaluate(() => {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = '/profile/logout';
      document.body.appendChild(form);
      form.requestSubmit();
    });

    await expect(page).toHaveURL(/\/profile\/login/);

    await page.goto('/profile');
    await expect(page).toHaveURL(/\/profile\/login/);
  });

  test('shows login page after logout with heading visible', async ({
    page,
  }) => {
    await page.goto('/');

    await page.evaluate(() => {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = '/profile/logout';
      document.body.appendChild(form);
      form.requestSubmit();
    });

    await expect(page).toHaveURL(/\/profile\/login/);
    await expect(
      page.getByRole('heading', { name: 'Welcome back' }),
    ).toBeVisible();
  });

  test('allows re-login after logout', async ({
    page,
    loginPage,
    testUser,
  }) => {
    await page.goto('/');

    await page.evaluate(() => {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = '/profile/logout';
      document.body.appendChild(form);
      form.requestSubmit();
    });

    await expect(page).toHaveURL(/\/profile\/login/);

    await loginPage.login(testUser.username, testUser.password);
    await loginPage.page.waitForURL(
      (url) => !url.pathname.startsWith('/profile/login'),
      { timeout: 30000 },
    );
  });
});
