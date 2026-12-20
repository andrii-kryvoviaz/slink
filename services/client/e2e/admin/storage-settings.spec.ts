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

const S3_CREDENTIALS = {
  region: 'us-east-1',
  bucket: 'e2e-bucket',
  key: 'e2e-key',
  secret: 'e2e-secret',
  endpoint: '',
  useCustomProvider: false,
  forcePathStyle: false,
  useIamRole: false,
};

test(
  'the usage widget shows for local storage and hides when usage metrics are disabled',
  { tag: '@serial' },
  async ({ api, page }) => {
    const provider = page.getByText('Amazon S3', { exact: true });
    const usage = page
      .locator('[data-slot="sidebar"]')
      .getByText('Images', { exact: true });

    try {
      await page.goto('/history');
      await expect(usage).toBeVisible();

      const current = await api.settings.getSettings();
      const storage = current.storage ?? {};
      await api.settings.updateSettings('storage', {
        ...storage,
        provider: 's3',
        adapter: { ...storage.adapter, s3: S3_CREDENTIALS },
      });

      await page.goto('/history');
      await expect(page.locator('html')).toHaveAttribute('data-ready', '');
      await expect(usage).toHaveCount(0);
      await expect(provider).toHaveCount(0);
      await expect(
        page.getByText('Failed to load storage usage', { exact: true }),
      ).toHaveCount(0);
    } finally {
      await restoreToLocal(api);
    }
  },
);

test(
  'the sidebar storage widget stays mounted while the root load reruns',
  { tag: '@serial' },
  async ({ page, api, adminSettingsPage }) => {
    await adminSettingsPage.gotoSecurity();
    await expect(adminSettingsPage.heading).toBeVisible();
    const widget = page
      .locator('[data-slot="sidebar"]')
      .getByText('Local Storage', { exact: true });
    await expect(widget).toBeVisible();
    await widget.evaluate((element) => {
      const state = window as unknown as { detached: boolean };
      state.detached = false;
      new MutationObserver(() => {
        if (!element.isConnected) state.detached = true;
      }).observe(document.body, { childList: true, subtree: true });
    });
    try {
      const rerun = page.waitForResponse(
        (response) => response.url().includes('__data.json') && response.ok(),
      );
      await adminSettingsPage.toggleSetting('accessAllowGuestUploads');
      await adminSettingsPage.saveAccessSettings();
      await rerun;
      await page.evaluate(() => new Promise<number>(requestAnimationFrame));
      await page.evaluate(() => new Promise<number>(requestAnimationFrame));
      expect(
        await page.evaluate(
          () => (window as unknown as { detached: boolean }).detached,
        ),
      ).toBe(false);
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
