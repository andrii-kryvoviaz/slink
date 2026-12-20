import { expect, test } from '@e2e/fixtures/auth.fixture';
import {
  createSsoProvider,
  deleteSsoProviders,
  uniqueSsoSlug,
} from '@e2e/helpers/ssoProviders';
import type { Page } from '@playwright/test';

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

  test('another provider remains editable while an earlier editor update is pending', async ({
    api,
    page,
    ssoSettingsPage,
  }) => {
    const first = await createSsoProvider(api, SLUG_PREFIX);
    const second = await createSsoProvider(api, SLUG_PREFIX);
    const release = Promise.withResolvers<void>();
    const started = Promise.withResolvers<void>();
    await page.route(
      `**/api/admin/oauth/providers/${first.id}`,
      async (route) => {
        if (route.request().method() !== 'PUT') return route.fallback();
        started.resolve();
        await release.promise;
        await route.continue();
      },
    );
    try {
      await ssoSettingsPage.gotoEdit(first.id);
      await ssoSettingsPage.clientIdInput.fill('pending-first-client');
      await ssoSettingsPage.updateProviderButton.click();
      await started.promise;
      await page
        .getByRole('link', { name: 'Back to SSO', exact: true })
        .click();
      await ssoSettingsPage
        .providerRow(second.slug)
        .getByRole('button', { name: 'Provider actions', exact: true })
        .click();
      await page.getByText('Edit', { exact: true }).click();
      await expect(ssoSettingsPage.clientIdInput).toHaveValue('e2e-client-id');
      await expect(ssoSettingsPage.customProviderNameInput).toBeEditable();
      await ssoSettingsPage.customProviderNameInput.fill(
        'Independently updated provider',
      );
      const saved = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname ===
            `/api/admin/oauth/providers/${second.id}` &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await ssoSettingsPage.updateProviderButton.click();
      await saved;
      await ssoSettingsPage.waitForList();
      await expect(ssoSettingsPage.providerRow(second.slug)).toContainText(
        'Independently updated provider',
      );
      const completed = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname ===
            `/api/admin/oauth/providers/${first.id}` &&
          response.request().method() === 'PUT',
      );
      release.resolve();
      const response = await completed;
      expect(response.ok()).toBe(true);
      await response.finished();
    } finally {
      release.resolve();
    }
  });

  test('the mounted provider list reconciles an editor update completed after returning to the list', async ({
    api,
    page,
    ssoSettingsPage,
  }) => {
    const provider = await createSsoProvider(api, SLUG_PREFIX);
    const release = Promise.withResolvers<void>();
    const started = Promise.withResolvers<void>();
    await page.route(
      `**/api/admin/oauth/providers/${provider.id}`,
      async (route) => {
        if (route.request().method() !== 'PUT') return route.fallback();
        started.resolve();
        await release.promise;
        await route.continue();
      },
    );
    try {
      await ssoSettingsPage.gotoEdit(provider.id);
      await ssoSettingsPage.customProviderNameInput.fill(
        'Updated while list remained mounted',
      );
      await ssoSettingsPage.updateProviderButton.click();
      await started.promise;
      await page
        .getByRole('link', { name: 'Back to SSO', exact: true })
        .click();
      const row = ssoSettingsPage.providerRow(provider.slug);
      await expect(row).toBeVisible();
      await expect(row).not.toContainText(
        'Updated while list remained mounted',
      );
      const saved = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname ===
            `/api/admin/oauth/providers/${provider.id}` &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      release.resolve();
      await saved;
      await expect(row).toContainText('Updated while list remained mounted');
      await expect(page).toHaveURL(/\/admin\/settings\/sso$/);
    } finally {
      release.resolve();
    }
  });

  test('keeps the submitted provider pending after its editable slug changes and reconciles after leaving', async ({
    page,
    api,
    ssoSettingsPage,
  }) => {
    const slug = uniqueSsoSlug(SLUG_PREFIX);
    await ssoSettingsPage.gotoNew();
    await ssoSettingsPage.selectCustomProvider();
    await ssoSettingsPage.fillCustomProviderForm(validFields(slug));
    const release = Promise.withResolvers<void>();
    let entered = false;
    const completed = Promise.withResolvers<void>();
    await page.route('**/api/admin/oauth/providers', async (route) => {
      if (route.request().method() !== 'POST') return route.continue();
      const response = await route.fetch();
      expect(response.status()).toBe(201);
      entered = true;
      await release.promise;
      await route.fulfill({ response });
      completed.resolve();
    });
    try {
      await ssoSettingsPage.addProviderButton.click();
      await expect.poll(() => entered).toBe(true);
      await expect(ssoSettingsPage.slugInput).toBeEditable();
      await ssoSettingsPage.slugInput.fill(uniqueSsoSlug(SLUG_PREFIX));
      await expect(ssoSettingsPage.addProviderButton).toBeDisabled();
      await expect(
        page.getByRole('button', { name: 'Change', exact: true }),
      ).toBeDisabled();
      await page.getByRole('link', { name: 'Dashboard', exact: true }).click();
      await expect(page).toHaveURL(/\/admin\/dashboard$/);
      release.resolve();
      await completed.promise;
      await expect
        .poll(async () =>
          (await api.oauth.listProviders()).some(
            (provider) => provider.slug === slug,
          ),
        )
        .toBe(true);
      await expect(page).toHaveURL(/\/admin\/dashboard$/);
      await ssoSettingsPage.gotoList();
      await expect(ssoSettingsPage.providerRow(slug)).toBeVisible();
    } finally {
      release.resolve();
    }
  });

  test('refreshes retained settings after a provider deletion finishes off the list page', async ({
    page,
    api,
    ssoSettingsPage,
  }) => {
    const { id, slug } = await createSsoProvider(api, SLUG_PREFIX);
    await ssoSettingsPage.gotoList();
    const release = Promise.withResolvers<void>();
    let entered = false;
    await page.route(`**/api/admin/oauth/providers/${id}`, async (route) => {
      if (route.request().method() !== 'DELETE') return route.continue();
      const response = await route.fetch();
      expect(response.ok()).toBe(true);
      entered = true;
      await release.promise;
      await route.fulfill({ response });
    });
    try {
      await ssoSettingsPage
        .providerRow(slug)
        .getByRole('button', { name: 'Provider actions', exact: true })
        .click();
      await page.getByText('Delete', { exact: true }).click();
      await page
        .getByRole('button', { name: 'Delete Provider', exact: true })
        .click();
      await expect.poll(() => entered).toBe(true);
      await page.keyboard.press('Escape');
      await expect(
        page.getByRole('button', { name: 'Delete Provider', exact: true }),
      ).toBeHidden();
      await page.locator('a[href="/admin/settings/security"]').first().click();
      await expect(page).toHaveURL(/\/admin\/settings\/security$/);
      const refreshed = page.waitForResponse(
        '**/admin/settings/security/__data.json*',
      );
      release.resolve();
      expect((await refreshed).ok()).toBe(true);
      await expect
        .poll(async () =>
          (await api.oauth.listProviders()).some(
            (provider) => provider.id === id,
          ),
        )
        .toBe(false);
      await expect(page).toHaveURL(/\/admin\/settings\/security$/);
    } finally {
      release.resolve();
    }
  });

  test('keeps the delete confirm open and reports the error when deletion fails', async ({
    page,
    api,
    ssoSettingsPage,
  }) => {
    const { id, slug } = await createSsoProvider(api, SLUG_PREFIX);
    await page.route(
      `**/api/admin/oauth/providers/${id}`,
      (route) => {
        if (route.request().method() !== 'DELETE') return route.fallback();
        return route.fulfill({
          status: 500,
          json: { message: 'Provider could not be deleted' },
        });
      },
      { times: 1 },
    );
    await ssoSettingsPage.gotoList();
    const confirm = page.getByRole('button', {
      name: 'Delete Provider',
      exact: true,
    });
    const item = page.getByText('Delete', { exact: true });
    await ssoSettingsPage.clickUntil(
      ssoSettingsPage
        .providerRow(slug)
        .getByRole('button', { name: 'Provider actions', exact: true }),
      item,
    );
    await ssoSettingsPage.clickUntil(item, confirm);

    await confirm.click();

    await expect(ssoSettingsPage.getToast()).toBeVisible();
    await expect(ssoSettingsPage.toastMessages()).not.toContainText([
      'Provider deleted',
    ]);
    await expect(confirm).toBeVisible();
    await expect(confirm).toBeEnabled();

    await confirm.click();

    await expect(confirm).toBeHidden();
    await expect(ssoSettingsPage.toastMessages().last()).toHaveText(
      'Provider deleted',
    );
  });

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
    const conflict = 'This was changed by someone else. Reload and try again.';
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
      ssoSettingsPage.toastMessages().filter({ hasText: conflict }),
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
