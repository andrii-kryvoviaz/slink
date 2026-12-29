import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { LayoutControls } from '../pages/LayoutControls';
import { PreferencesPage } from '../pages/PreferencesPage';

test(
  'a failed live visibility update restores the saved upload default',
  { tag: '@serial' },
  async ({ page, settingsApi }) => {
    await settingsApi.set('media', { allowOnlyPublicMedia: false });
    await page.goto('/upload');
    const badge = page
      .locator('button')
      .and(page.getByRole('button', { name: /^(Public|Private)$/ }));
    const original = await badge.innerText();
    await page.route('**/api/user/preferences', (route) =>
      route.fulfill({ status: 503, body: '{}' }),
    );
    await badge.click();
    await expect(badge).toHaveText(original);
    await expect(badge).toBeEnabled();
    await page.unroute('**/api/user/preferences');
    await page.reload();
    await expect(
      page
        .locator('button')
        .and(page.getByRole('button', { name: original.trim(), exact: true })),
    ).toBeVisible();
  },
);

test('a new account uses defaults and rejects a malformed preference switch', async ({
  signIn,
}) => {
  const account = unique('defaults');
  await provisionUser(account);
  const page = await signIn(account);
  const preferences = new PreferencesPage(page);
  await preferences.goto();
  await expect(preferences.autoPublishSwitch).toHaveAttribute(
    'aria-checked',
    'false',
  );
  await expect(preferences.landingPageTrigger).toHaveText('Explore');
  await expect(preferences.exifTrigger).toHaveText('Use server default');

  await preferences.selectOption(preferences.landingPageTrigger, 'Upload');
  const form = page.locator('form[action="?/updatePreferences"]');
  await form.evaluate((element: HTMLFormElement) => {
    element.addEventListener('formdata', (event) => {
      for (const name of [...event.formData.keys()]) {
        if (name.endsWith('.externalUploadAutoPublish')) {
          event.formData.set(name, 'TRUE');
        }
      }
    });
  });
  await page.getByRole('button', { name: 'Save Changes' }).click();
  await expect(
    form.getByText('Something went wrong', { exact: true }),
  ).toBeVisible();
  await page.reload();
  await expect(preferences.landingPageTrigger).toHaveText('Explore');
  await expect(preferences.autoPublishSwitch).toHaveAttribute(
    'aria-checked',
    'false',
  );
});

test.describe('Auto-publish preference', { tag: '@serial' }, () => {
  let page: Page;
  let preferencesPage: PreferencesPage;
  let layoutControls: LayoutControls;

  test.beforeEach(async ({ signIn }) => {
    const account = unique('apub');
    const api = await provisionUser(account);

    await api.preferences.updatePreferences({
      'media.externalUploadAutoPublish': true,
    });

    page = await signIn(account);
    preferencesPage = new PreferencesPage(page);
    layoutControls = new LayoutControls(page);
  });

  test('stays visible and enabled when only public images are allowed', async ({
    settingsApi,
  }) => {
    await settingsApi.set('media', { allowOnlyPublicMedia: true });

    await preferencesPage.goto();
    await expect(preferencesPage.heading).toBeVisible();

    await expect(preferencesPage.autoPublishSwitch).toBeVisible();
    await expect(preferencesPage.autoPublishSwitch).toHaveAttribute(
      'aria-checked',
      'true',
    );

    await preferencesPage.selectTheme('nord');
    await preferencesPage.save();

    await expect.poll(() => layoutControls.readTheme()).toBe('nord');

    await page.reload();
    await expect(preferencesPage.heading).toBeVisible();

    await expect(preferencesPage.autoPublishSwitch).toHaveAttribute(
      'aria-checked',
      'true',
    );
  });
});

test.describe('Preferences form forwarding', { tag: '@serial' }, () => {
  let page: Page;
  let preferencesPage: PreferencesPage;

  test.beforeEach(async ({ signIn }) => {
    const account = unique('pfwd');
    const api = await provisionUser(account);

    await api.preferences.updatePreferences({
      'media.externalUploadAutoPublish': true,
    });

    page = await signIn(account);
    preferencesPage = new PreferencesPage(page);
  });

  test('turning auto-publish off persists as off', async ({ settingsApi }) => {
    await settingsApi.set('media', {
      enableLicensing: true,
      allowOnlyPublicMedia: false,
    });

    await preferencesPage.goto();
    await expect(preferencesPage.heading).toBeVisible();

    await expect(preferencesPage.autoPublishSwitch).toHaveAttribute(
      'aria-checked',
      'true',
    );

    await preferencesPage.setSwitch(preferencesPage.autoPublishSwitch, false);

    await expect(preferencesPage.autoPublishSwitch).toHaveAttribute(
      'aria-checked',
      'false',
    );
    await expect(
      page.locator('input[name$=".externalUploadAutoPublish"]'),
    ).toHaveValue('false');

    await preferencesPage.saveAndReload();

    await expect(preferencesPage.autoPublishSwitch).toHaveAttribute(
      'aria-checked',
      'false',
    );
    await expect(preferencesPage.exifTrigger).toHaveText('Use server default');
    await expect(preferencesPage.licenseTrigger).toHaveText(
      'All Rights Reserved',
    );
  });

  test('only-public mode leaves the stored default visibility unchanged', async ({
    settingsApi,
  }) => {
    await settingsApi.set('media', { allowOnlyPublicMedia: false });

    await preferencesPage.goto();
    await expect(preferencesPage.heading).toBeVisible();

    await preferencesPage.selectOption(
      preferencesPage.visibilityTrigger,
      'Public',
    );
    await preferencesPage.saveAndReload();
    await expect(preferencesPage.visibilityTrigger).toHaveText('Public');

    await settingsApi.set('media', { allowOnlyPublicMedia: true });
    await preferencesPage.goto();
    await expect(preferencesPage.heading).toBeVisible();

    await expect(preferencesPage.visibilityTrigger).toHaveCount(0);
    await expect(page.locator('input[name$=".defaultVisibility"]')).toHaveCount(
      0,
    );
    await expect(preferencesPage.autoPublishSwitch).toBeAttached();

    await preferencesPage.selectOption(
      preferencesPage.landingPageTrigger,
      'Upload',
    );
    await preferencesPage.saveAndReload();

    await settingsApi.set('media', { allowOnlyPublicMedia: false });
    await page.reload();
    await expect(preferencesPage.heading).toBeVisible();

    await expect(preferencesPage.visibilityTrigger).toHaveText('Public');
    await expect(preferencesPage.landingPageTrigger).toHaveText('Upload');
  });

  test('licensing disabled leaves the stored default license unchanged', async ({
    settingsApi,
  }) => {
    await settingsApi.set('media', { enableLicensing: true });

    await preferencesPage.goto();
    await expect(preferencesPage.heading).toBeVisible();

    const licenseTitle = await preferencesPage.pickAnyLicense();
    await preferencesPage.saveAndReload();
    await expect(preferencesPage.licenseTrigger).toHaveText(licenseTitle);

    await settingsApi.set('media', { enableLicensing: false });
    await page.reload();
    await expect(preferencesPage.heading).toBeVisible();

    await expect(preferencesPage.licensingSection).toHaveCount(0);

    await preferencesPage.selectTheme('nord');
    await preferencesPage.saveAndReload();

    await settingsApi.set('media', { enableLicensing: true });
    await page.reload();
    await expect(preferencesPage.heading).toBeVisible();

    await expect(preferencesPage.licenseTrigger).toHaveText(licenseTitle);
  });
});
