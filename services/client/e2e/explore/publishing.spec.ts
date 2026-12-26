import type { BrowserContext, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { HistoryPage } from '../pages/HistoryPage';
import { ImageInfoPage } from '../pages/ImageInfoPage';
import { ImageSettingsPage } from '../pages/ImageSettingsPage';

test.describe(
  'Publishing while only public images are allowed',
  { tag: ['@serial', '@sc-1720'] },
  () => {
    let context: BrowserContext;
    let page: Page;
    let api: ApiClient;

    test.beforeEach(async ({ browser, settingsApi }) => {
      await settingsApi.set('image', { allowOnlyPublicImages: false });
      const account = unique('only');
      api = await provisionUser(account);
      context = await signInContext(browser, account);
      page = await context.newPage();
    });

    test.afterEach(async () => {
      await context?.close();
    });

    test('an owner publishes an old private image and cannot take it back', async ({
      settingsApi,
    }) => {
      const image = await api.content.uploadImage({ isPublic: false });
      await settingsApi.set('image', { allowOnlyPublicImages: true });
      const info = new ImageInfoPage(page);

      await info.goto(image);
      await expect(info.visibilityButton).toHaveAttribute(
        'aria-label',
        'Make public',
      );
      await info.saveDescription('Edited while private');
      await expect(
        page.getByText('Edited while private', { exact: true }),
      ).toBeVisible();
      await expect(info.visibilityButton).toHaveAttribute(
        'aria-label',
        'Make public',
      );
      expect(await api.content.getImageVisibility(image)).toBe(false);

      await info.visibilityButton.click();
      await expect(info.visibilityButton).toHaveCount(0);
      expect(await api.content.getImageVisibility(image)).toBe(true);

      await page.reload();
      await expect(info.deleteTrigger).toBeVisible();
      await expect(info.visibilityButton).toHaveCount(0);
    });

    test('the history batch action offers no Make Private', async ({
      settingsApi,
    }) => {
      const [visible, hidden] = await Promise.all([
        api.content.uploadImage({ isPublic: true }),
        api.content.uploadImage({ isPublic: false }),
      ]);
      await settingsApi.set('image', { allowOnlyPublicImages: true });
      const history = new HistoryPage(page);
      await history.useGridView();
      await history.goto();

      await history.selectCards(visible, hidden);
      const overlay = await history.openVisibility();
      const publish = overlay.getByRole('button', { name: 'Make Public' });
      await expect(publish).toBeVisible();
      await expect(
        overlay.getByRole('button', { name: 'Make Private' }),
      ).toHaveCount(0);

      await publish.click();
      await expect(overlay).toBeHidden();
      await expect
        .poll(() => api.content.getImageVisibility(hidden))
        .toBe(true);
      expect(await api.content.getImageVisibility(visible)).toBe(true);
    });
  },
);

test(
  'the image settings explain what Allow Only Public Images does while it is on',
  { tag: ['@serial', '@sc-1720'] },
  async ({ page, settingsApi }) => {
    await settingsApi.set('image', { allowOnlyPublicImages: false });
    const settings = new ImageSettingsPage(page);
    await settings.goto();
    await expect(settings.onlyPublicSwitch).toHaveAttribute(
      'aria-checked',
      'false',
    );
    await expect(settings.onlyPublicNotice).toHaveCount(0);
    await expect(page.getByText(/visibility cannot be changed/i)).toHaveCount(
      0,
    );

    await settings.allowOnlyPublic(true);
    await expect(settings.onlyPublicNotice).toBeVisible();
    await settings.save();
    await settings.goto();
    await expect(settings.onlyPublicNotice).toBeVisible();

    await settings.allowOnlyPublic(false);
    await expect(settings.onlyPublicNotice).toHaveCount(0);
  },
);
