import { expect, test } from '../fixtures/auth.fixture';

const SMB_CREDENTIALS = {
  host: '192.168.50.10',
  share: 'e2e-uploads',
  workgroup: 'E2EGROUP',
  username: 'e2e-smb-user',
  password: 'e2e-smb-secret',
};

const restoreToLocal = async (api: {
  settings: {
    getSettings: () => Promise<any>;
    updateSettings: (category: string, settings: object) => Promise<unknown>;
  };
}) => {
  const current = await api.settings.getSettings();
  const storage = current.storage ?? {};
  await api.settings.updateSettings('storage', {
    ...storage,
    provider: 'local',
  });
};

test(
  'disabled S3 usage hides the widget while malformed usage shows an error',
  { tag: '@serial' },
  async ({ page }) => {
    const path = '**/api/storage/usage';
    const error = page.getByText('Failed to load storage usage', {
      exact: true,
    });
    const provider = page.getByText('Amazon S3', { exact: true });
    const usage = page
      .locator('[data-slot="sidebar"]')
      .getByText('Images', { exact: true });
    const data = {
      provider: 's3',
      usedBytes: 3,
      totalBytes: null,
      fileCount: 1,
      usagePercentage: null,
      cacheBytes: 0,
      cacheFileCount: 0,
    };
    await page.route(path, (route) => route.fulfill({ json: data }), {
      times: 1,
    });
    await page.goto('/history');
    await expect(provider).toBeVisible();
    await expect(usage).toBeVisible();

    await page.route(path, (route) => route.fulfill({ json: {} }), {
      times: 1,
    });
    await page.reload();
    await expect(error).toBeVisible();

    await page.route(path, (route) => route.fulfill({ status: 204 }));
    const pending = page.waitForResponse(path);
    await page.reload();
    const response = await pending;
    expect(response.status()).toBe(204);
    await response.finished();
    await page.evaluate(() => new Promise<number>(requestAnimationFrame));
    await expect(error).toHaveCount(0);
    await expect(provider).toHaveCount(0);
    await expect(usage).toHaveCount(0);
    await expect(page.getByText('No storage data available')).toHaveCount(0);
  },
);

test.describe('Admin storage settings', { tag: '@serial' }, () => {
  test.beforeEach(async ({ storageSettingsPage }) => {
    await storageSettingsPage.goto();
    await expect(storageSettingsPage.heading).toBeVisible();
  });

  test.afterEach(async ({ api }) => {
    await restoreToLocal(api);
  });

  test('reveals SMB fields and saves an SMB provider without a validation error', async ({
    storageSettingsPage,
    api,
  }) => {
    await storageSettingsPage.selectProvider('Network Storage (SMB)');

    await expect(storageSettingsPage.smbHost).toBeVisible();
    await expect(storageSettingsPage.smbShare).toBeVisible();
    await expect(storageSettingsPage.smbWorkgroup).toBeVisible();
    await expect(storageSettingsPage.smbUsername).toBeVisible();
    await expect(storageSettingsPage.smbPassword).toBeVisible();

    await storageSettingsPage.fillSmbCredentials(SMB_CREDENTIALS);
    await storageSettingsPage.save();

    await expect
      .poll(async () => {
        const current = await api.settings.getSettings();
        const storage = current.storage ?? {};
        const smb = storage.adapter?.smb ?? {};
        return storage.provider === 'smb' && smb.host === SMB_CREDENTIALS.host;
      })
      .toBe(true);

    await expect(storageSettingsPage.errorToast).toBeHidden();
  });

  test('round-trips the SMB workgroup value across a reload', async ({
    page,
    storageSettingsPage,
  }) => {
    await storageSettingsPage.selectProvider('Network Storage (SMB)');
    await storageSettingsPage.fillSmbCredentials(SMB_CREDENTIALS);
    await storageSettingsPage.save();

    await page.reload();
    await expect(storageSettingsPage.heading).toBeVisible();
    await expect(storageSettingsPage.smbWorkgroup).toBeVisible();

    await expect(storageSettingsPage.providerTrigger).toHaveText(
      'Network Storage (SMB)',
    );
    await expect(storageSettingsPage.smbWorkgroup).toHaveValue(
      SMB_CREDENTIALS.workgroup,
    );
  });
});
