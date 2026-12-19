import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';
import { ExplorePage } from '@e2e/pages/ExplorePage';

const timing = { dismiss: 1000 } as const;

test(
  'guests ignore a stale bookmark flag and keep the public count',
  {
    tag: '@serial',
  },
  async ({ actor, baseURL, browser, settingsApi }) => {
    await settingsApi.set('access', { allowUnauthenticatedAccess: true });
    const owner = await actor('shell-guest');
    const image = await owner.content.uploadImage({ isPublic: true });
    const context = await browser.newContext({
      baseURL,
      storageState: { cookies: [], origins: [] },
    });
    try {
      const page = await context.newPage();
      const explore = new ExplorePage(page);
      const count = 7;
      await page.route(`**/api/image/${image}/public`, async (route) => {
        const response = await route.fetch();
        const body: {
          data?: Record<string, unknown>;
          isBookmarked?: boolean;
          bookmarkCount?: number;
        } = await response.json();
        Object.assign(body.data ?? body, {
          isBookmarked: true,
          bookmarkCount: count,
        });
        await route.fulfill({ response, json: body });
      });
      const detail = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === `/api/image/${image}/public` &&
          response.ok(),
        { timeout: 10000 },
      );
      const search = unique('absent').username;
      await page.goto(`/explore?search=${search}&searchBy=user&post=${image}`);
      await detail;
      await expect(explore.viewer).toBeVisible();
      await expect(
        page.locator('header a[href="/profile/login"]'),
      ).toBeVisible();
      const bookmark = explore.viewer
        .locator(`[data-post-id="${image}"]`)
        .locator('button[aria-pressed]');
      await expect(bookmark).toHaveText(String(count));
      await expect(bookmark).toHaveAttribute('aria-pressed', 'false');
    } finally {
      await context.close();
    }
  },
);

test('keeps the application frame when an expired session refreshes the current user', async ({
  browser,
  actor,
  baseURL,
  api,
}) => {
  const settings = await api.settings.getSettings();
  const owner = await actor('shell');
  const image = await owner.content.uploadImage({ isPublic: true });
  const account = unique('shell');
  await provisionUser(account);
  const context = await signInContext(browser, account);
  const page = await context.newPage();
  const explore = new ExplorePage(page);

  try {
    await page.goto(`/explore?post=${image}`);
    await expect(explore.viewer).toBeVisible();
    const bookmark = explore.viewer
      .locator(`[data-post-id="${image}"]`)
      .locator('button[aria-pressed]');
    await bookmark.click();
    await expect(bookmark).toHaveAttribute('aria-pressed', 'true');
    const notification = page.locator('[data-sonner-toast]').filter({
      hasText: /image bookmarked/i,
    });
    await expect(notification).toBeVisible();
    const header = await page
      .locator('[data-slot="sidebar-inset"] > header')
      .elementHandle();
    const viewport = await page
      .locator('[data-slot="sidebar-inset"] [data-slot="scroll-area-viewport"]')
      .first()
      .elementHandle();
    expect(header).not.toBeNull();
    expect(viewport).not.toBeNull();

    const logout = await context.request.post('/profile/logout', {
      form: {},
      headers: { origin: new URL(baseURL!).origin, accept: 'text/html' },
      maxRedirects: 0,
    });
    expect(logout.status()).toBe(302);
    expect((await context.cookies()).map(({ name }) => name)).not.toContain(
      'sessionId',
    );
    await page.route(
      `**/api/image/${image}/bookmark`,
      async (route) => {
        const response = await route.fetch();
        await route.fulfill({
          response,
          headers: { ...response.headers(), 'x-auth-refreshed': 'true' },
        });
      },
      { times: 1 },
    );
    await bookmark.click();

    await expect(page.locator('header a[href="/profile/login"]')).toBeVisible();
    await expect(notification).toHaveCount(0, { timeout: timing.dismiss });
    expect(await header!.evaluate((element) => element.isConnected)).toBe(true);
    expect(await viewport!.evaluate((element) => element.isConnected)).toBe(
      true,
    );
    await expect(
      page.getByRole('heading', { name: 'Welcome back' }),
    ).toBeVisible();
    await expect(explore.viewer).not.toBeVisible();
    await page.goBack();

    if (settings.access?.allowUnauthenticatedAccess) {
      await expect(page).toHaveURL(new RegExp(`/explore\\?post=${image}$`));
      await expect(explore.viewer).toBeVisible();
      await expect(
        explore.viewer.locator(
          `[data-post-id="${image}"] button[aria-pressed]`,
        ),
      ).toHaveAttribute('aria-pressed', 'false');
    } else {
      await expect(page).toHaveURL(/\/profile\/login/);
      await expect(
        page.getByRole('heading', { name: 'Welcome back' }),
      ).toBeVisible();
      await expect(explore.viewer).not.toBeVisible();
    }
    await expect(page.locator('header a[href="/profile/login"]')).toBeVisible();
  } finally {
    await context.close();
  }
});

test('the storage child follows its sidebar scope when collapsed and expanded', async ({
  page,
}) => {
  await page.goto('/history');
  const sidebar = page.locator('[data-slot="sidebar"][data-state]');
  const trigger = page.locator('[data-slot="sidebar-trigger"]');
  if ((await sidebar.getAttribute('data-state')) === 'collapsed') {
    await trigger.click();
  }
  await expect(sidebar).toHaveAttribute('data-state', 'expanded');
  await expect(
    sidebar.getByText('Local Storage', { exact: true }),
  ).toBeVisible();

  await trigger.click();
  await expect(sidebar).toHaveAttribute('data-state', 'collapsed');
  await expect(
    sidebar.getByText('Local Storage', { exact: true }),
  ).not.toBeVisible();

  await trigger.click();
  await expect(sidebar).toHaveAttribute('data-state', 'expanded');
  await expect(
    sidebar.getByText('Local Storage', { exact: true }),
  ).toBeVisible();
});
