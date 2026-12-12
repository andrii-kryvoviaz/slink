import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import {
  createSsoProvider,
  deleteSsoProviders,
  uniqueSsoSlug,
} from '../helpers/ssoProviders';

const SLUG_PREFIX = 'e2e-sso-form';
const BLANK = 'This value should not be blank.';
const INVALID_URL = 'This value is not a valid URL.';

const validFields = (slug: string) => ({
  name: 'E2E Form Provider',
  slug,
  discoveryUrl: 'https://sso-e2e.example.com',
  clientId: 'e2e-client-id',
  clientSecret: 'e2e-client-secret',
});

async function includesSecret(page: Page, method: 'POST' | 'PUT') {
  const request = await page.waitForRequest(
    (candidate) =>
      candidate.method() === method &&
      new URL(candidate.url()).pathname.includes('/admin/oauth/providers'),
  );
  return Object.hasOwn(request.postDataJSON(), 'clientSecret');
}

test.describe('Admin SSO provider form validation', { tag: '@serial' }, () => {
  test.afterEach(({ api }) => deleteSsoProviders(api, SLUG_PREFIX));

  test('shows a newly created provider when the response omits its id', async ({
    page,
    ssoSettingsPage,
  }) => {
    const slug = uniqueSsoSlug(SLUG_PREFIX);
    await ssoSettingsPage.gotoNew();
    await ssoSettingsPage.selectCustomProvider();
    await ssoSettingsPage.fillCustomProviderForm(validFields(slug));
    await page.route(
      '/api/admin/oauth/providers',
      async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(201);
        await route.fulfill({ response, json: {} });
      },
      { times: 1 },
    );

    await ssoSettingsPage.submitProvider(ssoSettingsPage.addProviderButton);
    await ssoSettingsPage.waitForList();
    await expect(ssoSettingsPage.providerRow(slug)).toBeVisible();
  });

  test('keeps the form open and shows the conflict when creation returns 409', async ({
    page,
    ssoSettingsPage,
  }) => {
    const message = 'This provider conflicts with the active sign-in policy.';
    await ssoSettingsPage.gotoNew();
    await ssoSettingsPage.selectCustomProvider();
    await ssoSettingsPage.fillCustomProviderForm(
      validFields(uniqueSsoSlug(SLUG_PREFIX)),
    );
    await page.route('/api/admin/oauth/providers', (route) =>
      route.fulfill({ status: 409, json: { error: { message } } }),
    );

    await ssoSettingsPage.submitProvider(ssoSettingsPage.addProviderButton);
    await expect(
      ssoSettingsPage.toastMessages().filter({ hasText: message }),
    ).toBeVisible();
    await expect(ssoSettingsPage.addProviderButton).toBeVisible();
  });

  test('shows inline errors for a blank custom provider', async ({
    page,
    ssoSettingsPage,
  }) => {
    await ssoSettingsPage.gotoNew();
    await ssoSettingsPage.selectCustomProvider();
    const secret = includesSecret(page, 'POST');
    await ssoSettingsPage.submitProvider(ssoSettingsPage.addProviderButton);
    expect(await secret).toBe(false);

    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.customProviderNameInput),
    ).toHaveText(BLANK);
    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.discoveryUrlInput),
    ).toHaveText(BLANK);
    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.clientIdInput),
    ).toHaveText(BLANK);
    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.clientSecretInput),
    ).toHaveText(BLANK);
    await expect(ssoSettingsPage.toastMessages()).toHaveCount(0);
  });

  test('shows an inline error for a slug that already exists', async ({
    api,
    ssoSettingsPage,
  }) => {
    const { slug } = await createSsoProvider(api, SLUG_PREFIX);

    await ssoSettingsPage.gotoNew();
    await ssoSettingsPage.selectCustomProvider();
    await ssoSettingsPage.fillCustomProviderForm(validFields(slug));
    await ssoSettingsPage.submitProvider(ssoSettingsPage.addProviderButton);

    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.slugInput),
    ).toHaveText(`OAuth provider "${slug}" already exists`);
    await expect(ssoSettingsPage.toastMessages()).toHaveCount(0);
  });

  test('shows inline errors when an edit blanks the client id and breaks the url', async ({
    api,
    page,
    ssoSettingsPage,
  }) => {
    const { id } = await createSsoProvider(api, SLUG_PREFIX);

    await ssoSettingsPage.gotoEdit(id);
    await expect(ssoSettingsPage.clientIdInput).toHaveValue('e2e-client-id');
    await ssoSettingsPage.clientIdInput.fill('');
    await ssoSettingsPage.discoveryUrlInput.fill('not a url');
    const secret = includesSecret(page, 'PUT');
    await ssoSettingsPage.submitProvider(ssoSettingsPage.updateProviderButton);
    expect(await secret).toBe(false);

    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.clientIdInput),
    ).toHaveText(BLANK);
    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.discoveryUrlInput),
    ).toHaveText(INVALID_URL);
    await expect(ssoSettingsPage.toastMessages()).toHaveCount(0);
  });
});
