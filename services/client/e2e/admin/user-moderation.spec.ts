import { expect, test } from '@e2e/fixtures/auth.fixture';
import { type Account, unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';
import { initial } from '@e2e/helpers/ssr';
import { AdminUsersPage } from '@e2e/pages/AdminUsersPage';
import { LoginPage } from '@e2e/pages/LoginPage';
import type { Page, Response } from '@playwright/test';

const submitLogout = (page: Page) =>
  page.evaluate(() => {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '/profile/logout';
    document.body.appendChild(form);
    form.requestSubmit();
  });

const SERVER_CONFLICT_MESSAGE = 'The optimistic lock on an entity failed.';
const CONFLICT_COPY = 'This was changed by someone else. Reload and try again.';

test.describe('Admin user moderation', () => {
  test(
    'shows the conflict toast and keeps the row when a suspend loses a race',
    { tag: '@sc-1203' },
    async ({ page }) => {
      const targetUser = unique('conflict');
      await provisionUser(targetUser);

      await page.route('**/api/user/status', (route) =>
        route.fulfill({
          status: 409,
          contentType: 'application/json',
          body: JSON.stringify({
            error: {
              title: 'Doctrine.ORM.OptimisticLockException',
              message: SERVER_CONFLICT_MESSAGE,
            },
          }),
        }),
      );

      const adminUsersPage = new AdminUsersPage(page);
      await adminUsersPage.goto();

      await expect(
        await adminUsersPage.badgeInRow(targetUser.username, 'Active'),
      ).toBeVisible();

      await adminUsersPage.clickAction(targetUser.username, 'Suspend');

      await expect(
        page.locator('[data-sonner-toast]').filter({ hasText: CONFLICT_COPY }),
      ).toBeVisible();
      await expect(page.getByText(SERVER_CONFLICT_MESSAGE)).toHaveCount(0);

      await page.keyboard.press('Escape');

      await expect(
        await adminUsersPage.badgeInRow(targetUser.username, 'Active'),
      ).toBeVisible();
      await expect(
        await adminUsersPage.badgeInRow(targetUser.username, 'Suspended'),
      ).toHaveCount(0);
    },
  );

  test('dashboard keeps the latest search after an older response arrives', async ({
    page,
  }) => {
    const first = unique('oldersearch');
    const second = unique('newersearch');
    await provisionUser(first);
    await provisionUser(second);
    let release: (() => void) | undefined;
    await page.route(
      (url) =>
        url.pathname === '/api/users/1/' &&
        url.searchParams.get('search') === first.username,
      async (route) => {
        const response = await route.fetch();
        await new Promise<void>((resolve) => (release = resolve));
        await route.fulfill({ response });
      },
    );
    try {
      await page.goto('/admin/dashboard');
      await expect(page.locator('html')).toHaveAttribute('data-ready', '');
      const search = page.getByRole('textbox', {
        name: 'Search users',
        exact: true,
      });
      await search.fill(first.username);
      await expect.poll(() => Boolean(release)).toBe(true);
      const latest = page.waitForResponse(
        (response) =>
          new URL(response.url()).searchParams.get('search') ===
          second.username,
      );
      await search.fill(second.username);
      expect((await latest).ok()).toBe(true);
      await expect(
        page.getByText(second.username, { exact: true }),
      ).toBeVisible();
      const stale = page.waitForResponse(
        (response) =>
          new URL(response.url()).searchParams.get('search') === first.username,
      );
      release?.();
      await stale;
      await expect(
        page.getByText(second.username, { exact: true }),
      ).toBeVisible();
      await expect(
        page.getByText(first.username, { exact: true }),
      ).toBeHidden();
      await expect(search).toHaveValue(second.username);
    } finally {
      release?.();
    }
  });

  test('dashboard loads latest users without interaction', async ({ page }) => {
    const listing = page.waitForResponse(
      (response) =>
        response.request().method() === 'GET' &&
        /^\/api\/users\/1\/?$/.test(new URL(response.url()).pathname),
    );
    await page.goto('/admin/dashboard');
    const response = await listing;
    expect(response.ok()).toBe(true);
    const { data }: { data: { displayName: string }[] } = await response.json();
    expect(data.length).toBeGreaterThan(0);
    for (const user of data) {
      await expect(
        page.getByText(user.displayName, { exact: true }).first(),
      ).toBeVisible();
    }
  });

  test('dashboard moderation survives a manual refresh', async ({ page }) => {
    const target = unique('dashboardrefresh');
    await provisionUser(target);
    await page.goto('/admin/dashboard');
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    const search = page.getByRole('textbox', {
      name: 'Search users',
      exact: true,
    });
    const searched = page.waitForResponse(
      (response) =>
        response.request().method() === 'GET' &&
        new URL(response.url()).pathname === '/api/users/1/' &&
        new URL(response.url()).searchParams.get('search') === target.username,
    );
    await search.fill(target.username);
    expect((await searched).ok()).toBe(true);
    const card = page
      .getByText(target.username, { exact: true })
      .locator(
        'xpath=ancestor::div[contains(concat(" ", normalize-space(@class), " "), " group ")][1]',
      );
    await expect(card.getByText('Active', { exact: true })).toBeVisible();
    const refresh = page
      .getByRole('heading', { name: 'Latest Users', exact: true })
      .locator('xpath=ancestor::div[.//input[@aria-label="Search users"]][1]')
      .locator('button')
      .first();
    const loaded = page.waitForResponse(
      (response) =>
        response.request().method() === 'GET' &&
        /^\/api\/users\/1\/?$/.test(new URL(response.url()).pathname) &&
        new URL(response.url()).searchParams.get('search') === target.username,
    );
    await refresh.click();
    expect((await loaded).ok()).toBe(true);
    await expect(card).toBeVisible();
    await card.getByRole('button', { name: 'Actions', exact: true }).click();
    const changed = page.waitForResponse(
      (response) =>
        response.request().method() === 'PATCH' &&
        new URL(response.url()).pathname === '/api/user/status',
    );
    await page.getByRole('menuitem', { name: 'Suspend', exact: true }).click();
    const response = await changed;
    expect(response.ok()).toBe(true);
    expect(await response.finished()).toBeNull();
    await expect(
      page.getByRole('menuitem', { name: 'Suspend', exact: true }),
    ).toBeHidden();
    await expect(card.getByText('Suspended', { exact: true })).toBeVisible();
    const refreshed = page.waitForResponse(
      (response) =>
        response.request().method() === 'GET' &&
        /^\/api\/users\/1\/?$/.test(new URL(response.url()).pathname) &&
        new URL(response.url()).searchParams.get('search') === target.username,
    );
    await refresh.click();
    expect((await refreshed).ok()).toBe(true);
    await expect(card.getByText('Suspended', { exact: true })).toBeVisible();
  });

  test('suspends a user from the admin list and blocks their login', async ({
    page,
    browser,
    layoutControls,
  }) => {
    const targetUser = unique('suspend');
    await provisionUser(targetUser);

    const adminUsersPage = new AdminUsersPage(page);
    await layoutControls.setSettingCookie(
      'table',
      JSON.stringify({ users: { pageSize: AdminUsersPage.PAGE_SIZE } }),
    );
    const path = '/api/users/1/';
    const listing = await page.request.get(path, {
      params: { limit: AdminUsersPage.PAGE_SIZE, orderBy: 'updatedAt' },
    });
    expect(listing.ok()).toBe(true);
    const { data }: { data: Pick<Account, 'username'>[] } =
      await listing.json();
    const main = await initial(page, AdminUsersPage.URL, path);
    expect(data.some(({ username }) => main.includes(`>${username}<`))).toBe(
      true,
    );
    await adminUsersPage.waitForLoadedList();

    await expect(
      await adminUsersPage.badgeInRow(targetUser.username, 'Active'),
    ).toBeVisible();

    await adminUsersPage.runAction(targetUser.username, 'Suspend');

    await expect(
      await adminUsersPage.badgeInRow(targetUser.username, 'Suspended'),
    ).toBeVisible();

    const context = await browser.newContext({ storageState: undefined });
    const loginPage = new LoginPage(await context.newPage());
    const response = await loginPage.login(
      targetUser.username,
      targetUser.password,
    );
    await loginPage.expectRejected(response);
    await context.close();
  });

  test('the list reflects a user reactivated from the grid', async ({
    page,
  }) => {
    const target = unique('grid');
    await provisionUser(target);
    const users = new AdminUsersPage(page);
    await users.goto();
    await users.runAction(target.username, 'Suspend');
    await expect(
      await users.badgeInRow(target.username, 'Suspended'),
    ).toBeVisible();

    const settled = async (pending: Promise<Response>) => {
      const response = await pending;
      expect(response.ok()).toBe(true);
      expect(await response.finished()).toBeNull();
      const { data }: { data: Pick<Account, 'email'>[] } =
        await response.json();
      for (const { email } of data) {
        await expect(page.getByText(email, { exact: true })).toBeVisible();
      }
    };
    const first = page.waitForResponse(
      (response) =>
        response.request().method() === 'GET' &&
        new URL(response.url()).pathname === '/api/users/1/',
    );
    await users.switchViewMode('Grid');
    await settled(first);
    const email = page.getByText(target.email, { exact: true });
    const more = page.getByRole('button', { name: 'Load More', exact: true });
    while (!(await email.isVisible())) {
      await expect(more).toBeEnabled();
      const next = page.waitForResponse(
        (response) =>
          response.request().method() === 'GET' &&
          /^\/api\/users\/[0-9]+\/$/.test(new URL(response.url()).pathname),
      );
      await more.click();
      await settled(next);
    }
    const card = email.locator(
      'xpath=ancestor::div[.//button[@aria-label="Actions"]][1]',
    );
    await expect(card.getByText('Suspended', { exact: true })).toBeVisible();
    await card.getByRole('button', { name: 'Actions', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Activate', exact: true }).click();
    await expect(card.getByText('Active', { exact: true })).toBeVisible();

    await users.switchViewMode('List');
    await users.waitForLoadedList();
    await expect(
      await users.badgeInRow(target.username, 'Active'),
    ).toBeVisible();
  });

  test('a failed user deletion keeps the selected option and can be retried', async ({
    page,
    api,
  }) => {
    const target = unique('retrydelete');
    await provisionUser(target);
    const record = await api.users.findUserByEmail(target.email);
    const users = new AdminUsersPage(page);
    await users.goto();
    const row = await users.rowByUsername(target.username);
    await users.openDeleteConfirmation(row);
    await users.setPurge(true);

    const endpoint = `**/api/user/${record.id}`;
    await page.route(
      endpoint,
      (route) =>
        route.fulfill({
          status: 503,
          json: { message: 'Temporary user deletion failure' },
        }),
      { times: 1 },
    );
    const failed = page.waitForResponse(endpoint);
    await users.confirmDeletion();
    expect((await failed).status()).toBe(503);
    await expect(row).toBeVisible();
    await expect(users.purgeOption).toHaveAttribute('aria-checked', 'true');
    await expect(users.confirmDeleteButton).toBeEnabled();

    const retry = page.waitForResponse(endpoint);
    await users.confirmDeletion();
    expect((await retry).ok()).toBe(true);
    await expect(users.confirmDeleteButton).toBeHidden();
    await expect(row).toBeHidden();
  });

  test('suspending a user spins only the Suspend item', async ({ page }) => {
    const member = unique('spinner');
    await provisionUser(member);
    const release = Promise.withResolvers<void>();
    await page.route('**/api/user/status', async (route) => {
      if (route.request().method() !== 'PATCH') return route.fallback();
      await release.promise;
      await route.fallback();
    });

    try {
      const users = new AdminUsersPage(page);
      await users.goto();
      const row = await users.rowByUsername(member.username);
      const suspend = page.getByRole('menuitem', {
        name: 'Suspend',
        exact: true,
      });
      const makeAdmin = page.getByRole('menuitem', {
        name: 'Make Admin',
        exact: true,
      });
      await users.openActions(row, suspend);
      await suspend.click();

      await expect(suspend.locator('.animate-spin')).toBeVisible();
      await expect(makeAdmin.locator('.animate-spin')).toHaveCount(0);
    } finally {
      release.resolve();
    }
  });

  test('the spinner is still shown after the menu is closed and reopened during the request', async ({
    page,
  }) => {
    const member = unique('reopen');
    await provisionUser(member);
    const release = Promise.withResolvers<void>();
    await page.route('**/api/user/status', async (route) => {
      if (route.request().method() !== 'PATCH') return route.fallback();
      await release.promise;
      await route.fallback();
    });

    try {
      const users = new AdminUsersPage(page);
      await users.goto();
      const row = await users.rowByUsername(member.username);
      const suspend = page.getByRole('menuitem', {
        name: 'Suspend',
        exact: true,
      });
      await users.openActions(row, suspend);
      await suspend.click();
      await expect(suspend.locator('.animate-spin')).toBeVisible();

      await page.keyboard.press('Escape');
      await expect(suspend).toBeHidden();
      await users.openActions(row, suspend);

      await expect(suspend.locator('.animate-spin')).toBeVisible();
    } finally {
      release.resolve();
    }
  });

  test('reactivates a suspended user and restores their login', async ({
    page,
    browser,
    api,
  }) => {
    const targetUser = unique('reactivate');
    await provisionUser(targetUser);

    const record = await api.users.findUserByEmail(targetUser.email);
    await api.users.changeUserStatus(record.id, 'suspended');

    const adminUsersPage = new AdminUsersPage(page);
    await adminUsersPage.goto();

    await expect(
      await adminUsersPage.badgeInRow(targetUser.username, 'Suspended'),
    ).toBeVisible();

    await adminUsersPage.runAction(targetUser.username, 'Activate');

    await expect(
      await adminUsersPage.badgeInRow(targetUser.username, 'Active'),
    ).toBeVisible();

    const context = await browser.newContext({ storageState: undefined });
    const loginPage = new LoginPage(await context.newPage());
    await loginPage.login(targetUser.username, targetUser.password);
    await loginPage.page.waitForURL(
      (url) => !url.pathname.startsWith('/profile/login'),
      { timeout: 30000 },
    );
    await context.close();
  });

  test('revokes admin and drops the admin navigation after re-login', async ({
    page,
    browser,
  }) => {
    const targetUser = unique('revokeadmin');
    await provisionUser(targetUser, { admin: true });

    const targetContext = await signInContext(browser, targetUser);
    const targetPage = await targetContext.newPage();

    await targetPage.goto('/');
    await expect(
      targetPage.getByRole('link', { name: 'Dashboard' }),
    ).toBeVisible();
    await expect(targetPage.getByRole('link', { name: 'Users' })).toBeVisible();

    const adminUsersPage = new AdminUsersPage(page);
    await adminUsersPage.goto();

    await expect(
      await adminUsersPage.badgeInRow(targetUser.username, 'Admin'),
    ).toBeVisible();

    await adminUsersPage.runAction(targetUser.username, 'Remove Admin');

    await expect(
      await adminUsersPage.badgeInRow(targetUser.username, 'User'),
    ).toBeVisible();

    await submitLogout(targetPage);
    await expect(targetPage).toHaveURL(/\/profile\/login/);

    const targetLogin = new LoginPage(targetPage);
    await targetLogin.login(targetUser.username, targetUser.password);
    await targetPage.waitForURL(
      (url) => !url.pathname.startsWith('/profile/login'),
      { timeout: 30000 },
    );

    await targetPage.goto('/');
    await expect(
      targetPage.getByRole('link', { name: 'Explore' }),
    ).toBeVisible();
    await expect(
      targetPage.getByRole('link', { name: 'Dashboard' }),
    ).toHaveCount(0);
    await expect(targetPage.getByRole('link', { name: 'Users' })).toHaveCount(
      0,
    );

    await targetContext.close();
  });
});
