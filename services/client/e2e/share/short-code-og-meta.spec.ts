import { expect, test } from '../fixtures/auth.fixture';
import { slink } from '../helpers/slink';

const DISCORD_BOT_USER_AGENT =
  'Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)';

test.describe('Short code OG meta', { tag: '@serial' }, () => {
  test.use({ userAgent: DISCORD_BOT_USER_AGENT });

  test('serves a fetchable og:image to a crawler when guest browsing is disabled', async ({
    page,
    api,
    settingsApi,
  }) => {
    await settingsApi.set('access', {
      allowUnauthenticatedAccess: false,
      requireAuthForMediaShares: false,
    });

    const imageId = await api.content.uploadImage({ isPublic: true });
    const share = await api.shares.publishMediaShare(imageId);
    const code = api.shares.getShortCode(share);
    expect(code).not.toBeNull();

    await page.goto(`/i/${code}`);

    const meta = page.locator('meta[property="og:image"]');
    await expect(meta).toHaveAttribute('content', /^https?:\/\//);
    const ogImage = String(await meta.getAttribute('content'));

    const response = await page.request.get(ogImage);
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('image');
  });

  for (const target of ['media', 'image'] as const) {
    test(
      `describes a share that targets /${target}/ to a crawler`,
      { tag: '@sc-1226' },
      async ({ page, api, settingsApi }) => {
        await settingsApi.set('access', {
          allowUnauthenticatedAccess: true,
          requireAuthForMediaShares: false,
        });
        const imageId = await api.content.uploadImage({ isPublic: true });
        const { fileName } = await api.content.getMediaDetail(imageId);
        const share = await api.shares.publishMediaShare(imageId);
        slink(
          'dbal:run-sql',
          `UPDATE share SET target_url = '/${target}/${fileName}' WHERE uuid = '${share.shareId}'`,
        );

        await page.goto(`/i/${api.shares.getShortCode(share)}`);

        const meta = (property: string) =>
          page.locator(`meta[property="og:${property}"]`);
        await expect(meta('title')).toHaveAttribute('content', fileName);
        await expect(meta('image')).toHaveAttribute(
          'content',
          new RegExp(`/${target}/${fileName}$`),
        );
        await expect(meta('image:width')).toHaveAttribute('content', /^[1-9]/);
        await expect(meta('image:height')).toHaveAttribute('content', /^[1-9]/);
      },
    );
  }
});
