import { expect, test } from '@e2e/fixtures/auth.fixture';
import { createUniquePng } from '@e2e/helpers/uniqueImage';
import { ImageSettingsPage } from '@e2e/pages/ImageSettingsPage';

const OVERSIZED_PADDING_BYTES = 3 * 1024 * 1024;
const timing = { frame: 100, flush: 1_000 } as const;
const INIT_UPLOAD_URL = /\/api\/upload\/chunked$/;

const oversizedPng = () => {
  const { buffer, name } = createUniquePng();

  return {
    name,
    mimeType: 'image/png',
    buffer: Buffer.concat([buffer, Buffer.alloc(OVERSIZED_PADDING_BYTES)]),
  };
};

test.describe('Image settings enforcement', { tag: '@serial' }, () => {
  test(
    'saves the upload rules as media settings and reloads them',
    { tag: '@sc-1227' },
    async ({ page, api, settingsApi }) => {
      await settingsApi.set('media', { allowOnlyPublicMedia: false });
      const settings = new ImageSettingsPage(page);
      await settings.goto();
      await settings.allowOnlyPublic(true);
      await settings.save();

      await expect
        .poll(
          async () =>
            (await api.settings.getSettings()).media?.allowOnlyPublicMedia,
        )
        .toBe(true);
      const published = await api.settings.getPublicSettings();
      expect(published.media.allowOnlyPublicMedia).toBe(true);
      expect(published.image).not.toHaveProperty('maxSize');

      await page.reload();
      await expect(settings.onlyPublicSwitch).toHaveAttribute(
        'aria-checked',
        'true',
      );
    },
  );

  test('saves the chosen upload formats by name and reloads them', async ({
    page,
    api,
    settingsApi,
  }) => {
    await settingsApi.set('media', { allowedFormats: 'png,jpeg,webp' });
    const settings = new ImageSettingsPage(page);
    await settings.goto();
    await settings.formatPill('JPEG').click();
    await settings.formatPill('GIF').click();
    await settings.save();

    await expect
      .poll(async () => (await api.settings.getSettings()).media.allowedFormats)
      .toBe('png,gif,webp');

    await page.reload();
    for (const name of ['PNG', 'GIF', 'WebP']) {
      await expect(settings.formatPill(name)).toHaveAttribute(
        'aria-pressed',
        'true',
      );
    }
    await expect(settings.formatPill('JPEG')).toHaveAttribute(
      'aria-pressed',
      'false',
    );
  });

  test(
    'removes a video format and leaves the image formats as they were',
    { tag: '@sc-1022' },
    async ({ page, api, settingsApi }) => {
      await settingsApi.set('media', {
        allowedFormats: 'png,jpeg',
        allowedVideoFormats: 'all',
      });
      const settings = new ImageSettingsPage(page);
      await settings.goto();
      await settings.videoPill('WebM').click();
      await settings.save();

      await expect
        .poll(async () => {
          const { media } = await api.settings.getSettings();
          return [media.allowedVideoFormats, media.allowedFormats];
        })
        .toEqual(['mp4,mov,mkv', 'png,jpeg']);

      await page.reload();
      for (const name of ['MP4', 'MOV', 'MKV']) {
        await expect(settings.videoPill(name)).toHaveAttribute(
          'aria-pressed',
          'true',
        );
      }
      await expect(settings.videoPill('WebM')).toHaveAttribute(
        'aria-pressed',
        'false',
      );
      for (const name of ['PNG', 'JPEG']) {
        await expect(settings.formatPill(name)).toHaveAttribute(
          'aria-pressed',
          'true',
        );
      }
      await expect(settings.formatPill('GIF')).toHaveAttribute(
        'aria-pressed',
        'false',
      );
    },
  );

  test('persists Save when leaving the settings layout immediately', async ({
    page,
    api,
    settingsApi,
  }) => {
    const previous = (await api.settings.getSettings()).media.maxSize;
    const amount = String(parseInt(previous, 10) + 1);
    const unit = previous.replace(/[\d\s]/g, '');
    const settings = new ImageSettingsPage(page);
    try {
      await settings.gotoWithPausedClock(() => settings.goto());
      await settings.fillMaxSize(amount);
      await settings.form.evaluate((form) =>
        form.addEventListener(
          'submit',
          () => form.setAttribute('data-submitted', 'true'),
          { once: true },
        ),
      );
      await settings.saveButton.click({ force: true, noWaitAfter: true });
      await expect(settings.form).toHaveAttribute('data-submitted', 'true');
      await page
        .getByRole('link', { name: 'Dashboard', exact: true })
        .click({ force: true, noWaitAfter: true });
      await page.clock.runFor(timing.frame);
      await expect(page).toHaveURL(/\/admin\/dashboard$/);
      await expect(settings.maxSizeInput).toHaveCount(0);
      await page.clock.runFor(timing.flush);
      await expect
        .poll(async () => (await api.settings.getSettings()).media.maxSize)
        .toBe(amount + unit);
    } finally {
      await settingsApi.set('media', { maxSize: previous });
    }
  });

  test('keeps Save disabled through settings invalidation', async ({
    page,
    api,
    hold,
    settingsApi,
  }) => {
    const previous = (await api.settings.getSettings()).media.maxSize;
    const settings = new ImageSettingsPage(page);
    try {
      await settings.goto();
      await settings.fillMaxSize(String(parseInt(previous, 10) + 1));
      const reload = await hold('**/admin/settings/image/__data.json*', 'GET', {
        fetched: true,
      });
      await settings.saveButton.click();
      await reload.started;
      await expect(settings.saveButton).toBeDisabled();
      reload.release();
      await expect(settings.saveButton).toBeEnabled();
    } finally {
      await settingsApi.set('media', { maxSize: previous });
    }
  });

  test('rejects an upload larger than the max size saved in the admin form', async ({
    page,
    api,
    settingsApi,
    uploadPage,
  }) => {
    const defaultSettings = await api.settings.getDefaultSettings();
    const defaultMaxSize: string = defaultSettings?.media?.maxSize;

    expect(typeof defaultMaxSize).toBe('string');

    const unit = defaultMaxSize.replace(/[\d\s]/g, '');
    const amount = parseInt(defaultMaxSize, 10) === 1 ? '2' : '1';

    await settingsApi.set('media', { maxSize: defaultMaxSize });

    const imageSettingsPage = new ImageSettingsPage(page);
    await imageSettingsPage.goto();
    await imageSettingsPage.fillMaxSize(amount);
    await imageSettingsPage.save();

    await expect
      .poll(async () => {
        const current = await api.settings.getSettings();
        return current.media?.maxSize;
      })
      .toBe(`${amount}${unit}`);

    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    const rejection = page.waitForResponse(
      (response) =>
        INIT_UPLOAD_URL.test(response.url()) &&
        response.request().method() === 'POST',
    );

    await uploadPage.uploadFilesExpectingRequest([oversizedPng()]);

    expect((await rejection).status()).toBe(413);

    const toast = await uploadPage.waitForToast();
    await expect(toast).toContainText(/too large/i);

    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
    await expect(page).toHaveURL(/\/upload/);
  });

  test('rejects an upload in a format removed from the allowed formats', async ({
    page,
    settingsApi,
    uploadPage,
  }) => {
    await settingsApi.set('media', { allowedFormats: 'jpeg' });

    let uploadRequested = false;
    page.on('request', (request) => {
      if (INIT_UPLOAD_URL.test(request.url()) && request.method() === 'POST') {
        uploadRequested = true;
      }
    });

    await uploadPage.goto();
    await expect(uploadPage.heading).toBeVisible();

    await expect(page.getByText('Supported formats')).toBeVisible();
    await expect(page.getByText('PNG')).toHaveCount(0);

    const { buffer, name } = createUniquePng();

    await expect(async () => {
      await uploadPage.fileInput.setInputFiles([]);
      await uploadPage.fileInput.setInputFiles({
        name,
        mimeType: 'image/png',
        buffer,
      });
      await expect(uploadPage.getToast()).toBeAttached({ timeout: 2000 });
    }).toPass({ timeout: 15000 });

    const toast = uploadPage.getToast();
    await expect(toast).toContainText('Unsupported file format');
    await expect(toast).toContainText(/not supported/i);

    await expect(uploadPage.successHeading).toBeHidden();
    await expect(uploadPage.multiUploadHeading).toBeHidden();
    await expect(uploadPage.heading).toBeVisible();
    await expect(page).toHaveURL(/\/upload/);
    expect(uploadRequested).toBe(false);
  });
});
