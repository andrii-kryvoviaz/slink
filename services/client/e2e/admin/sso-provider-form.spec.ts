import { expect, test } from '../fixtures/auth.fixture';
import { createSsoProvider, deleteSsoProviders } from '../helpers/ssoProviders';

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

test.describe('Admin SSO provider form validation', { tag: '@serial' }, () => {
  test.afterEach(({ api }) => deleteSsoProviders(api, SLUG_PREFIX));

  test('shows inline errors for a blank custom provider', async ({
    ssoSettingsPage,
  }) => {
    await ssoSettingsPage.gotoNew();
    await ssoSettingsPage.selectCustomProvider();
    await ssoSettingsPage.submitProvider(ssoSettingsPage.addProviderButton);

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
    ssoSettingsPage,
  }) => {
    const { id } = await createSsoProvider(api, SLUG_PREFIX);

    await ssoSettingsPage.gotoEdit(id);
    await expect(ssoSettingsPage.clientIdInput).toHaveValue('e2e-client-id');
    await ssoSettingsPage.clientIdInput.fill('');
    await ssoSettingsPage.discoveryUrlInput.fill('not a url');
    await ssoSettingsPage.submitProvider(ssoSettingsPage.updateProviderButton);

    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.clientIdInput),
    ).toHaveText(BLANK);
    await expect(
      ssoSettingsPage.fieldError(ssoSettingsPage.discoveryUrlInput),
    ).toHaveText(INVALID_URL);
    await expect(ssoSettingsPage.toastMessages()).toHaveCount(0);
  });
});
