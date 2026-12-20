import { expect, test } from '../fixtures/auth.fixture';
import { createSsoProvider, deleteSsoProviders } from '../helpers/ssoProviders';

const SLUG_PREFIX = 'e2e-sso-order';

test.describe('Admin SSO provider order', { tag: '@serial' }, () => {
  test.afterEach(async ({ api }) => {
    await deleteSsoProviders(api, SLUG_PREFIX);
  });

  test('moves a provider above another and keeps the order after reload', async ({
    api,
    page,
    ssoSettingsPage,
  }) => {
    const first = await createSsoProvider(api, SLUG_PREFIX);
    const second = await createSsoProvider(api, SLUG_PREFIX);
    const rows = page.getByRole('listitem');
    const order = async () => {
      const texts = await rows.allInnerTexts();
      return [first.slug, second.slug].toSorted(
        (left, right) =>
          texts.findIndex((text) => text.includes(left)) -
          texts.findIndex((text) => text.includes(right)),
      );
    };

    await ssoSettingsPage.gotoList();
    await expect(ssoSettingsPage.providerRow(first.slug)).toBeVisible();
    await expect(ssoSettingsPage.providerRow(second.slug)).toBeVisible();
    await expect.poll(order).toEqual([first.slug, second.slug]);

    const moved = page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname ===
          '/api/admin/oauth/providers/sort-order' &&
        response.request().method() === 'PATCH',
    );
    await ssoSettingsPage
      .providerRow(second.slug)
      .getByLabel('Drag to reorder')
      .dragTo(rows.filter({ hasText: first.slug }), {
        targetPosition: { x: 8, y: 2 },
      });
    expect((await moved).ok()).toBe(true);

    await expect.poll(order).toEqual([second.slug, first.slug]);

    await page.reload();
    await expect.poll(order).toEqual([second.slug, first.slug]);
  });
});
