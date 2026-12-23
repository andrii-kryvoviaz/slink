import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { LayoutControls } from '../pages/LayoutControls';
import { PreferencesPage } from '../pages/PreferencesPage';

const BOGUS_THEMES = ['solarized', '"><script>alert(1)</script>'];

test.describe('Theme preference', () => {
  let page: Page;
  let preferencesPage: PreferencesPage;
  let layoutControls: LayoutControls;

  test.beforeEach(async ({ signIn }) => {
    const account = unique('theme');
    await provisionUser(account);

    page = await signIn(account);
    preferencesPage = new PreferencesPage(page);
    layoutControls = new LayoutControls(page);
  });

  for (const mode of ['light', 'dark'] as const) {
    test(`picking a theme repaints the ${mode} surface and persists across reload`, async () => {
      await preferencesPage.goto();
      await expect(preferencesPage.heading).toBeVisible();

      await layoutControls.setMode(mode);
      expect(await layoutControls.readTheme()).toBe('default');
      const backgroundBefore = await layoutControls.readSurfaceBackground();

      await preferencesPage.selectTheme('nord');
      await preferencesPage.save();

      await expect.poll(() => layoutControls.readTheme()).toBe('nord');
      await expect
        .poll(() => layoutControls.readSettingCookie('theme'))
        .toBe('nord');
      await expect
        .poll(() => layoutControls.readSurfaceBackground())
        .not.toBe(backgroundBefore);

      await page.reload();
      await expect(preferencesPage.heading).toBeVisible();

      expect(await layoutControls.readTheme()).toBe('nord');
      expect(await layoutControls.readSettingCookie('theme')).toBe('nord');
      expect(await layoutControls.readSurfaceBackground()).not.toBe(
        backgroundBefore,
      );
      expect(await layoutControls.isDark()).toBe(mode === 'dark');
    });
  }

  test('an unrecognised theme cookie falls back to the default theme', async () => {
    for (const bogusTheme of BOGUS_THEMES) {
      await layoutControls.setThemeCookie(bogusTheme);
      expect(await layoutControls.readSettingCookie('theme')).toBe(bogusTheme);

      const response = await page.goto('/preferences');
      const html = (await response?.text()) ?? '';

      expect(html).toContain('data-theme="default"');
      expect(html).not.toContain(bogusTheme);
      expect(await layoutControls.readTheme()).toBe('default');
    }
  });
});
