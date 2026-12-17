import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import { LayoutControls } from '@e2e/pages/LayoutControls';

test(
  'a cache refresh completed after account expiry cannot show the old account success notice',
  { tag: '@serial' },
  async ({ browser, actor, baseURL }) => {
    const account = unique('cache-expiry');
    const api = await provisionUser(account, { admin: true });
    const owner = await actor('cache-owner');
    const publicImage = await owner.content.uploadImage({ isPublic: true });
    const cached = await api.content.uploadImage({ isPublic: false });
    expect(
      await api.content.getImageContent(cached, 'webp', { width: '64' }),
    ).toBe(200);
    const context = await signInContext(browser, account);
    const page = await context.newPage();
    const release = Promise.withResolvers<void>();
    const refreshing = Promise.withResolvers<void>();
    const settled = Promise.withResolvers<void>();
    let intercepted = false;
    let expired = false;
    try {
      await new LayoutControls(page).setSettingCookie(
        'sidebar',
        JSON.stringify({ expanded: true }),
      );
      await page.goto('/admin/settings/storage');
      await expect(page.locator('html')).toHaveAttribute('data-ready', '');
      await expect(
        page
          .locator('[data-slot="sidebar"]')
          .getByText('Cache', { exact: true }),
      ).toBeVisible();
      await page.route(
        '**/api/storage/usage',
        async (route) => {
          intercepted = true;
          try {
            const response = await route.fetch();
            refreshing.resolve();
            await release.promise;
            await route.fulfill({ response });
          } catch (error) {
            if (
              !expired ||
              !(error instanceof Error) ||
              !error.message.includes('Route is already handled')
            )
              throw error;
          } finally {
            settled.resolve();
          }
        },
        { times: 1 },
      );
      await page
        .getByRole('button', { name: 'Clear Cache', exact: true })
        .click();
      const cleared = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === '/api/storage/cache' &&
          response.request().method() === 'DELETE' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Confirm', exact: true }).click();
      const payload: { message?: string; data?: { message?: string } } = await (
        await cleared
      ).json();
      const message = payload.message ?? payload.data?.message;
      if (!message) throw new Error('Expected cache clearance message');
      await refreshing.promise;
      await page.locator('a[href="/explore"]').first().click();
      const explore = new ExplorePage(page);
      await explore
        .cardFor(publicImage)
        .getByRole('button', { name: /^View image / })
        .click();
      const bookmark = explore.viewer
        .locator(`[data-post-id="${publicImage}"]`)
        .getByRole('button', { name: 'Save', exact: true });
      await expect(bookmark).toBeVisible();
      const logout = await context.request.post('/profile/logout', {
        form: {},
        headers: { origin: new URL(baseURL!).origin, accept: 'text/html' },
        maxRedirects: 0,
      });
      expect(logout.status()).toBe(302);
      expired = true;
      await page.route(
        `**/api/image/${publicImage}/bookmark`,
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
      await expect(
        page.locator('header a[href="/profile/login"]'),
      ).toBeVisible();
      release.resolve();
      await settled.promise;
      const active = page
        .locator('[data-sonner-toast]:not([data-removed="true"])')
        .filter({ hasText: message });
      expect(await active.count()).toBe(0);
      await expect(
        page.locator('[data-sonner-toast]').filter({ hasText: message }),
      ).toHaveCount(0);
    } finally {
      release.resolve();
      if (intercepted) await settled.promise;
      await context.close();
    }
  },
);

test(
  'a rejected cache clearance keeps the displayed usage and allows another attempt',
  { tag: '@serial' },
  async ({ api, page }) => {
    const image = await api.content.uploadImage({ isPublic: false });
    expect(
      await api.content.getImageContent(image, 'webp', { width: '64' }),
    ).toBe(200);
    await new LayoutControls(page).setSettingCookie(
      'sidebar',
      JSON.stringify({ expanded: true }),
    );
    await page.goto('/admin/settings/storage');
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    const cache = page
      .locator('[data-slot="sidebar"]')
      .getByText('Cache', { exact: true });
    await expect(cache).toBeVisible();
    await page.route('**/api/storage/cache', (route) =>
      route.fulfill({
        status: 503,
        json: { message: 'Cache clearance failed.' },
      }),
    );
    await page
      .getByRole('button', { name: 'Clear Cache', exact: true })
      .click();
    const failed = page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname === '/api/storage/cache' &&
        response.status() === 503,
    );
    await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await failed;
    await expect(
      page.getByRole('button', { name: 'Clear Cache', exact: true }),
    ).toBeEnabled();
    await expect(cache).toBeVisible();
  },
);

test(
  'clearing cached images refreshes sidebar usage without replacing the application frame',
  { tag: '@serial' },
  async ({ api, page }) => {
    const image = await api.content.uploadImage({ isPublic: false });
    expect(
      await api.content.getImageContent(image, 'webp', { width: '64' }),
    ).toBe(200);
    await new LayoutControls(page).setSettingCookie(
      'sidebar',
      JSON.stringify({ expanded: true }),
    );
    await page.goto('/admin/settings/storage');
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    const cache = page
      .locator('[data-slot="sidebar"]')
      .getByText('Cache', { exact: true });
    await expect(cache).toBeVisible();
    const header = await page
      .locator('[data-slot="sidebar-inset"] > header')
      .elementHandle();
    const viewport = await page
      .locator('[data-slot="sidebar-inset"] [data-slot="scroll-area-viewport"]')
      .first()
      .elementHandle();
    const release = Promise.withResolvers<void>();
    const started = Promise.withResolvers<void>();
    await page.route('**/api/storage/cache', async (route) => {
      if (route.request().method() !== 'DELETE') return route.fallback();
      const response = await route.fetch();
      expect(response.ok()).toBe(true);
      started.resolve();
      await release.promise;
      await route.fulfill({ response });
    });
    try {
      await page
        .getByRole('button', { name: 'Clear Cache', exact: true })
        .click();
      const completed = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === '/api/storage/cache' &&
          response.request().method() === 'DELETE' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Confirm', exact: true }).click();
      await started.promise;
      await expect(
        page.getByRole('button', { name: 'Clearing...', exact: true }),
      ).toBeDisabled();
      release.resolve();
      await completed;
      await expect(
        page.getByRole('button', { name: 'Clear Cache', exact: true }),
      ).toBeEnabled();
      await expect(cache).toHaveCount(0);
      expect(await header!.evaluate((element) => element.isConnected)).toBe(
        true,
      );
      expect(await viewport!.evaluate((element) => element.isConnected)).toBe(
        true,
      );
    } finally {
      release.resolve();
    }
  },
);
