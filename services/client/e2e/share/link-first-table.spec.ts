import { expect, test } from '../fixtures/auth.fixture';

const EXPIRY_LABEL = /^\s*(\d+h|\d+d|\d+w|\d+mo|\d+y|Expired|—)\s*$/;

const timing = {
  far: 12 * 24 * 60 * 60 * 1000,
  soon: 3 * 60 * 60 * 1000,
  near: 60 * 60 * 1000,
  past: 2 * 60 * 60 * 1000,
} as const;

test.use({
  permissions: ['clipboard-read', 'clipboard-write'],
});

test.describe('Link-first shares table', () => {
  test('shows the short link, copies the full url and labels expiry', async ({
    api,
    page,
    sharesPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const share = await api.shares.publishImageShare(imageId);
    await api.shares.setShareExpiration(
      share.shareId,
      new Date(Date.now() + timing.far).toISOString(),
    );

    await sharesPage.goto();
    await expect(sharesPage.heading).toBeVisible();

    const row = sharesPage.rowForImage(imageId);
    await expect(row).toHaveCount(1);

    await expect(sharesPage.shortLinkFor(row)).toHaveText(
      share.shareUrl.replace(/^https?:\/\//, ''),
    );

    await row.hover();
    await sharesPage.copyLinkButton(row).click();

    await expect(sharesPage.copiedIndicator(row)).toBeVisible();

    const clipboardUrl = await page.evaluate(() =>
      navigator.clipboard.readText(),
    );
    expect(clipboardUrl).toBe(share.shareUrl);

    const expiresCell = await sharesPage.expiresCell(row);
    await expect(expiresCell).toHaveText(EXPIRY_LABEL);
    await expect(expiresCell).not.toHaveText('—');
  });

  test('labels sub-day expiry in hours', async ({ api, sharesPage }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const share = await api.shares.publishImageShare(imageId);
    await api.shares.setShareExpiration(
      share.shareId,
      new Date(Date.now() + timing.soon).toISOString(),
    );

    await sharesPage.goto();
    await expect(sharesPage.heading).toBeVisible();

    const row = sharesPage.rowForImage(imageId);
    await expect(row).toHaveCount(1);

    await expect(await sharesPage.expiresCell(row)).toHaveText(/^\s*\d+h\s*$/);
  });

  test('marks an expired share and dims its row', async ({
    api,
    page,
    sharesPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const share = await api.shares.publishImageShare(imageId);
    await api.shares.setShareExpiration(
      share.shareId,
      new Date(Date.now() + timing.near).toISOString(),
    );
    await page.clock.setFixedTime(Date.now() + timing.past);

    await sharesPage.goto();
    await expect(sharesPage.heading).toBeVisible();

    const row = sharesPage.rowForImage(imageId);
    await expect(row).toHaveCount(1);
    await expect(await sharesPage.expiresCell(row)).toHaveText('Expired');
    await expect(row.locator('td').first().locator('> *').first()).toHaveCSS(
      'opacity',
      '0.6',
    );
  });

  test('renders a placeholder when a share never expires', async ({
    api,
    sharesPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    await api.shares.publishImageShare(imageId);

    await sharesPage.goto();
    await expect(sharesPage.heading).toBeVisible();

    const row = sharesPage.rowForImage(imageId);
    await expect(row).toHaveCount(1);

    await expect(await sharesPage.expiresCell(row)).toHaveText('—');
  });
});
