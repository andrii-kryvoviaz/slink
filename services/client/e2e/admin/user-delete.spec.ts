import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { provisionUser } from '../helpers/provisioning';

const PASSWORD = 'TestPass123!';

type Target = {
  account: Account;
  api: ApiClient;
  id: string;
};

const createTarget = async (
  admin: ApiClient,
  label: string,
): Promise<Target> => {
  const account = unique(label);
  const api = await provisionUser(account);
  const { id } = await admin.users.findUserByEmail(account.email);

  return { account, api, id };
};

test.describe('Admin user deletion', { tag: '@serial' }, () => {
  test('soft delete removes the row immediately and it stays gone after reload', async ({
    page,
    api,
    adminUsersPage,
  }) => {
    const target = await createTarget(api, 'sdel');

    await adminUsersPage.goto();
    const row = await adminUsersPage.rowByUsername(target.account.username);

    await expect(row.getByText(target.account.email)).toBeVisible();

    await adminUsersPage.openDeleteConfirmation(row);

    await expect(
      adminUsersPage.menu.getByText(target.account.email),
    ).toBeVisible();
    await expect(adminUsersPage.disableOption).toHaveAttribute(
      'aria-checked',
      'true',
    );

    await adminUsersPage.confirmDeletion();

    await expect(row).toHaveCount(0);

    await page.reload();
    await adminUsersPage.expectUserAbsent(target.account.username);
  });

  for (const stale of [false, true]) {
    const reason = stale ? 'with a stale total' : 'with a current total';
    test(`retrying after removal of the final user on page two returns to page one ${reason}`, async ({
      page,
      api,
      adminUsersPage,
      layoutControls,
    }) => {
      const prefix = `retry${Date.now().toString(36)}`;
      const kept = unique(`${prefix}a`);
      const removed = unique(`${prefix}b`);
      await provisionUser(kept);
      await provisionUser(removed);
      const other = stale ? await createTarget(api, `${prefix}c`) : undefined;
      await layoutControls.setSettingCookie(
        'userAdmin',
        JSON.stringify({ viewMode: 'grid' }),
      );
      await layoutControls.setSettingCookie(
        'table',
        JSON.stringify({ users: { pageSize: 1 } }),
      );
      const listing = (url: URL) => /^\/api\/users\/\d+\/$/.test(url.pathname);
      await page.route(listing, (route) => {
        const url = new URL(route.request().url());
        url.searchParams.set('search', `e2e-${prefix}`);
        url.searchParams.set('orderBy', 'email');
        url.searchParams.set('order', 'asc');
        return route.continue({ url: url.href });
      });
      await page.goto('/admin/user');
      await adminUsersPage.useListView();
      const survivor = adminUsersPage.rowFor(kept.username);
      const target = adminUsersPage.rowFor(removed.username);
      await expect(survivor).toBeVisible();
      await adminUsersPage.nextPageButton.click();
      await expect(target).toBeVisible();
      if (other) {
        await expect(adminUsersPage.nextPageButton).toBeEnabled();
        await api.users.purgeUser(other.id);
      } else {
        await expect(adminUsersPage.nextPageButton).toBeDisabled();
      }

      await adminUsersPage.openDeleteConfirmation(target);
      await expect(adminUsersPage.menu.getByText(removed.email)).toBeVisible();
      await page.route(
        listing,
        (route) =>
          route.fulfill({ status: 503, json: { message: 'Unavailable' } }),
        { times: 1 },
      );
      await adminUsersPage.confirmDeletion();
      const retry = page.getByRole('button', { name: 'Retry', exact: true });
      await expect(retry).toBeVisible();
      await expect(target).toHaveCount(0);
      await retry.click();
      await expect(survivor).toBeVisible();
      await expect(adminUsersPage.currentPageButton).toHaveText('1');
      await expect(retry).toBeHidden();
    });
  }

  test('removing a user while the next page loads still lands on the next page', async ({
    page,
    adminUsersPage,
    layoutControls,
  }) => {
    const prefix = `turn${Date.now().toString(36)}`;
    const accounts = ['a', 'b', 'c', 'd'].map((suffix) =>
      unique(`${prefix}${suffix}`),
    );
    for (const account of accounts) await provisionUser(account);
    await layoutControls.setSettingCookie(
      'userAdmin',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await layoutControls.setSettingCookie(
      'table',
      JSON.stringify({ users: { pageSize: 2 } }),
    );
    let release = () => {};
    const gate = new Promise<void>((resolve) => {
      release = resolve;
    });
    const listing = /^.*\/api\/users\/(\d+)\/(?:\?.*)?$/;
    await page.route(listing, async (route) => {
      const url = new URL(route.request().url());
      url.searchParams.set('search', `e2e-${prefix}`);
      url.searchParams.set('orderBy', 'email');
      url.searchParams.set('order', 'asc');
      if (url.pathname.endsWith('/2/')) await gate;
      await route.continue({ url: url.href }).catch(() => undefined);
    });

    await page.goto('/admin/user');
    await adminUsersPage.useListView();
    const row = (index: number) => adminUsersPage.rowFor(accounts[index].email);
    await expect(row(0)).toBeVisible();
    await expect(row(1)).toBeVisible();

    await adminUsersPage.openDeleteConfirmation(row(0));
    await expect(
      adminUsersPage.menu.getByText(accounts[0].email),
    ).toBeVisible();
    const requested = page.waitForRequest((request) =>
      new URL(request.url()).pathname.endsWith('/users/2/'),
    );
    await adminUsersPage.nextPageButton.dispatchEvent('click');
    await requested;
    await adminUsersPage.confirmDeletion();
    await expect(row(0)).toHaveCount(0);
    release();

    await expect(adminUsersPage.currentPageButton).toHaveText('2');
    await expect(row(3)).toBeVisible();
    await expect(row(1)).toHaveCount(0);
  });

  test('deleting from the second grid page keeps loaded users and reaches the remaining users', async ({
    page,
    adminUsersPage,
    layoutControls,
  }) => {
    const prefix = `grid${Date.now().toString(36)}`;
    const accounts = ['a', 'b', 'c', 'd', 'e', 'f'].map((suffix) =>
      unique(`${prefix}${suffix}`),
    );
    for (const account of accounts) await provisionUser(account);
    await layoutControls.setSettingCookie(
      'userAdmin',
      JSON.stringify({ viewMode: 'list' }),
    );
    await layoutControls.setSettingCookie(
      'table',
      JSON.stringify({ users: { pageSize: 2 } }),
    );
    await page.route(/^.*\/api\/users\/\d+\/(?:\?.*)?$/, (route) => {
      const url = new URL(route.request().url());
      url.searchParams.set('search', `e2e-${prefix}`);
      url.searchParams.set('orderBy', 'email');
      url.searchParams.set('order', 'asc');
      return route.continue({ url: url.href });
    });

    await page.goto('/admin/user');
    await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
    await adminUsersPage.switchViewMode('Grid');
    const more = page.getByRole('button', { name: 'Load More', exact: true });
    const email = (index: number) =>
      page.getByText(accounts[index].email, { exact: true });
    await expect(email(0)).toBeVisible();
    await expect(email(2)).toHaveCount(0);
    await more.click();
    await expect(email(3)).toBeVisible();
    await expect(email(4)).toHaveCount(0);

    const removed = email(2);
    const card = removed.locator(
      'xpath=ancestor::div[.//button[@aria-label="Actions"]][1]',
    );
    await adminUsersPage.openDeleteConfirmation(card);
    await expect(
      adminUsersPage.menu.getByText(accounts[2].email),
    ).toBeVisible();
    await adminUsersPage.confirmDeletion();
    await expect(removed).toHaveCount(0);
    for (const index of [0, 1, 3]) {
      await expect(email(index)).toBeVisible();
    }

    await more.click();
    for (const index of [0, 1, 3, 4, 5]) {
      await expect(email(index)).toHaveCount(1);
    }
    await expect(removed).toHaveCount(0);
    await expect(more).toBeHidden();
  });

  test('purges from the row actions and removes the row immediately', async ({
    api,
    adminUsersPage,
  }) => {
    const target = await createTarget(api, 'prow');

    await adminUsersPage.goto();
    const row = await adminUsersPage.rowByUsername(target.account.username);

    await adminUsersPage.openDeleteConfirmation(row);
    await adminUsersPage.setPurge(true);
    await adminUsersPage.confirmDeletion();

    await expect(row).toHaveCount(0);
    await expect(adminUsersPage.rows.first()).toBeVisible();
  });

  test('offers both outcomes at once with wording that never changes on selection', async ({
    api,
    adminUsersPage,
  }) => {
    const target = await createTarget(api, 'warn');

    await adminUsersPage.goto();
    const row = await adminUsersPage.rowByUsername(target.account.username);

    await adminUsersPage.openDeleteConfirmation(row);

    await expect(adminUsersPage.undoNotice).toBeVisible();
    await expect(adminUsersPage.disableOption).toBeVisible();
    await expect(adminUsersPage.purgeOption).toBeVisible();
    await expect(adminUsersPage.disableOption).toContainText(
      'Keeps their uploads and content',
    );
    await expect(adminUsersPage.purgeOption).toContainText(
      'Deletes their images, collections, and bookmarks by others. Comments stay, shown as deleted.',
    );
    await expect(adminUsersPage.disableOption).toHaveAttribute(
      'aria-checked',
      'true',
    );
    await expect(adminUsersPage.purgeOption).toHaveAttribute(
      'aria-checked',
      'false',
    );

    const before = await adminUsersPage.optionTexts();

    await adminUsersPage.setPurge(true);
    await expect(adminUsersPage.disableOption).toHaveAttribute(
      'aria-checked',
      'false',
    );
    expect(await adminUsersPage.optionTexts()).toEqual(before);

    await adminUsersPage.setPurge(false);
    expect(await adminUsersPage.optionTexts()).toEqual(before);

    await api.users.purgeUser(target.id);
  });

  test('keeps the confirmation layout static while the outcome is switched', async ({
    api,
    adminUsersPage,
  }) => {
    const target = await createTarget(api, 'stbl');

    await adminUsersPage.goto();
    const row = await adminUsersPage.rowByUsername(target.account.username);

    await adminUsersPage.openDeleteConfirmation(row);
    await expect(adminUsersPage.purgeOption).toBeVisible();
    await adminUsersPage.menu.evaluate((el) =>
      Promise.all(el.getAnimations({ subtree: true }).map((a) => a.finished)),
    );

    const before = await adminUsersPage.confirmDeleteButton.boundingBox();

    await adminUsersPage.setPurge(true);

    const after = await adminUsersPage.confirmDeleteButton.boundingBox();

    expect(after).toEqual(before);

    await api.users.purgeUser(target.id);
  });

  test('renders comments of a purged author as deleted', async ({
    page,
    api,
    actor,
    explorePage,
  }) => {
    const target = await createTarget(api, 'cmnt');
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const content = `Comment by a purged author ${Date.now()}`;

    await target.api.content.createComment(imageId, content);
    await api.users.purgeUser(target.id);

    await page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const comment = explorePage.viewer
      .locator('div')
      .filter({ hasText: content })
      .last();

    await expect(comment).toBeVisible();
    await expect(comment.getByText('[deleted]')).toBeVisible();
    await expect(comment.getByText(target.account.username)).toHaveCount(0);
  });

  test('removes images of a purged user from explore', async ({
    api,
    explorePage,
  }) => {
    const target = await createTarget(api, 'imgs');
    await target.api.content.uploadImage({ isPublic: true });

    await explorePage.goto();
    await explorePage.search(target.account.username);
    await expect(explorePage.feedItems).toHaveCount(1);

    await api.users.purgeUser(target.id);

    await explorePage.goto();
    await explorePage.search(target.account.username);
    await expect(explorePage.feedItems).toHaveCount(0);
  });

  test(
    'frees the email of a purged user for a new signup',
    { tag: '@anonymous' },
    async ({ api, signupPage }) => {
      const target = await createTarget(api, 'mail');
      await api.users.purgeUser(target.id);

      const username = `e2email${Date.now().toString(36)}`;

      await signupPage.signup({
        username,
        email: target.account.email,
        password: PASSWORD,
        confirm: PASSWORD,
      });

      await expect(signupPage.page).toHaveURL(/\/profile\/awaiting-approval/, {
        timeout: 15000,
      });

      await expect
        .poll(
          async () => {
            const user = await api.users.findUserByEmail(target.account.email);
            return user?.username;
          },
          { timeout: 15000 },
        )
        .toBe(username);
    },
  );
});
