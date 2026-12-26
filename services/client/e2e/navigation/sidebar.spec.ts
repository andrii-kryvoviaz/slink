import { expect, test } from '../fixtures/auth.fixture';
import { render } from '../helpers/ssr';

test.describe('Sidebar', () => {
  test('toggles the sidebar and persists the collapsed state across reload', async ({
    page,
    layoutControls,
  }) => {
    await page.goto('/');
    await layoutControls.sidebarTrigger.waitFor({ state: 'visible' });

    const sidebar = page.locator('[data-slot="sidebar"][data-state]');
    await expect(sidebar).toHaveAttribute('data-state', 'expanded');

    await layoutControls.toggleSidebar();

    await expect(sidebar).toHaveAttribute('data-state', 'collapsed');
    await expect
      .poll(async () => {
        const cookie = await layoutControls.readSettingCookie('sidebar');
        return cookie ? Boolean(JSON.parse(cookie).expanded) : null;
      })
      .toBe(false);

    const html = await render(page, '/');
    expect(html).toMatch(
      /data-slot="sidebar"[^>]*data-state="collapsed"|data-state="collapsed"[^>]*data-slot="sidebar"/,
    );
    await expect(sidebar).toHaveAttribute('data-state', 'collapsed');
  });

  test(
    'keeps a sidebar toggle made while the root load is in flight',
    { tag: '@serial' },
    async ({ api, hold, page, layoutControls, adminSettingsPage }) => {
      await adminSettingsPage.gotoSecurity();
      await expect(adminSettingsPage.heading).toBeVisible();
      await layoutControls.sidebarTrigger.waitFor({ state: 'visible' });
      const sidebar = page.locator('[data-slot="sidebar"][data-state]');
      const before = await sidebar.getAttribute('data-state');
      const flipped = before === 'expanded' ? 'collapsed' : 'expanded';
      const reload = await hold(
        (url) =>
          url.pathname.endsWith('__data.json') &&
          url.searchParams.has('x-sveltekit-invalidated'),
        'GET',
      );
      try {
        const reloaded = page.waitForResponse(
          (response) => response.url().includes('__data.json') && response.ok(),
        );
        await adminSettingsPage.toggleSetting('accessAllowGuestUploads');
        await adminSettingsPage.saveAccessSettings();
        await reload.started;
        await layoutControls.toggleSidebar();
        await expect(sidebar).toHaveAttribute('data-state', flipped);
        reload.release();
        await reloaded;
        await page.evaluate(() => new Promise<number>(requestAnimationFrame));
        await expect(sidebar).toHaveAttribute('data-state', flipped);
      } finally {
        await api.settings.updateSettings('access', {
          allowGuestUploads: false,
          allowUnauthenticatedAccess: true,
          requireAuthForMediaShares: false,
          requireAuthForCollectionShares: false,
          requireSsl: false,
        });
      }
    },
  );
});
