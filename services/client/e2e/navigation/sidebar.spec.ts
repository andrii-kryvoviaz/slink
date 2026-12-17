import { expect, test } from '../fixtures/auth.fixture';

test.describe('Sidebar', () => {
  test('toggles the sidebar and persists the collapsed state across reload', async ({
    page,
    layoutControls,
  }) => {
    await page.goto('/');
    await layoutControls.sidebarTrigger.waitFor({ state: 'visible' });

    const initialCookie = await layoutControls.readSettingCookie('sidebar');
    const initialExpanded = initialCookie
      ? Boolean(JSON.parse(initialCookie).expanded)
      : true;

    await layoutControls.toggleSidebar();

    await expect
      .poll(async () => {
        const cookie = await layoutControls.readSettingCookie('sidebar');
        return cookie ? Boolean(JSON.parse(cookie).expanded) : null;
      })
      .toBe(!initialExpanded);

    await page.reload();
    await layoutControls.sidebarTrigger.waitFor({ state: 'visible' });

    const persisted = await layoutControls.readSettingCookie('sidebar');
    expect(persisted).not.toBeNull();
    expect(Boolean(JSON.parse(persisted as string).expanded)).toBe(
      !initialExpanded,
    );
  });

  test(
    'keeps a sidebar toggle made while the root load is in flight',
    { tag: '@serial' },
    async ({ api, page, layoutControls, adminSettingsPage }) => {
      await adminSettingsPage.gotoSecurity();
      await expect(adminSettingsPage.heading).toBeVisible();
      await layoutControls.sidebarTrigger.waitFor({ state: 'visible' });
      const sidebar = page.locator('[data-slot="sidebar"][data-state]');
      const before = await sidebar.getAttribute('data-state');
      const flipped = before === 'expanded' ? 'collapsed' : 'expanded';
      const release = Promise.withResolvers<void>();
      const held = Promise.withResolvers<void>();
      await page.route(
        (url) =>
          url.pathname.endsWith('__data.json') &&
          url.searchParams.has('x-sveltekit-invalidated'),
        async (route) => {
          held.resolve();
          await release.promise;
          await route.continue();
        },
      );
      try {
        const reloaded = page.waitForResponse(
          (response) => response.url().includes('__data.json') && response.ok(),
        );
        await adminSettingsPage.toggleSetting('accessAllowGuestUploads');
        await adminSettingsPage.saveAccessSettings();
        await held.promise;
        await layoutControls.toggleSidebar();
        await expect(sidebar).toHaveAttribute('data-state', flipped);
        release.resolve();
        await reloaded;
        await page.evaluate(() => new Promise<number>(requestAnimationFrame));
        await expect(sidebar).toHaveAttribute('data-state', flipped);
      } finally {
        release.resolve();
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
