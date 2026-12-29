import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { expireToken, sessionId } from '@e2e/helpers/renewal';
import { live } from '@e2e/helpers/ssr';
import { type Page } from '@playwright/test';
import { createReadStream } from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

const PIXEL_PNG = path.resolve(
  path.dirname(fileURLToPath(import.meta.url)),
  '../fixtures/pixel.png',
);

const DEFAULT_CUSTOMIZATION = {
  siteName: 'Slink',
  siteDescription: 'Fast and secure image sharing service',
  logoUrl: '',
};

const BRANDING_LOGO_URL = /\/api\/branding\/logo\?v=[0-9a-f]{8}$/;

function siteNameInput(page: Page) {
  return page.locator('input[name="customizationSiteName"]');
}

function logoUrlInput(page: Page) {
  return page.locator('input[name="customizationLogoUrl"]');
}

function customizationForm(page: Page) {
  return page.locator('form').filter({ has: siteNameInput(page) });
}

function siteNameItem(page: Page) {
  return page
    .locator('div.relative.flex-col', { has: siteNameInput(page) })
    .last();
}

async function gotoCustomization(page: Page) {
  await page.goto('/admin/settings/customization');
  await expect(siteNameInput(page)).toBeVisible();
  await live(page);
}

async function fillSiteName(page: Page, value: string) {
  const resetTrigger = siteNameItem(page).getByLabel('Reset to default value');

  await expect(async () => {
    await siteNameInput(page).fill(value);
    await expect(resetTrigger).toHaveCSS('pointer-events', 'auto', {
      timeout: 1000,
    });
  }).toPass({ timeout: 15000 });
}

async function saveCustomization(page: Page) {
  const saved = page.waitForResponse(
    (response) =>
      response.url().endsWith('/api/settings') &&
      response.request().method() === 'POST',
  );
  const reloaded = page.waitForEvent('load');

  await customizationForm(page)
    .getByRole('button', { name: 'Save Changes' })
    .click();

  expect((await saved).ok()).toBe(true);
  await reloaded;
}

test.describe('Admin customization settings', { tag: '@serial' }, () => {
  test.afterEach(async ({ api }) => {
    await api.settings.updateSettings('customization', DEFAULT_CUSTOMIZATION);
  });

  test('round-trips a custom site name to admin chrome and the public login page', async ({
    page,
    browser,
  }) => {
    const customName = 'Acme Screens';

    await gotoCustomization(page);
    await fillSiteName(page, customName);
    await saveCustomization(page);

    await expect(page).toHaveTitle(new RegExp(`\\| ${customName}$`));
    await expect(
      page.getByRole('link', { name: customName, exact: true }).first(),
    ).toBeVisible();

    const anonymousContext = await browser.newContext({
      storageState: undefined,
    });
    const anonymousPage = await anonymousContext.newPage();
    await anonymousPage.goto('/profile/login');
    await expect(
      anonymousPage.getByText(`Sign in to continue to ${customName}`),
    ).toBeVisible();
    await anonymousContext.close();
  });

  test('rejects an oversized site name with a customization.siteName violation', async ({
    api,
  }) => {
    const response = await fetch(`${API_URL}/api/settings`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${api.token}`,
      },
      body: JSON.stringify({
        category: 'customization',
        settings: {
          ...DEFAULT_CUSTOMIZATION,
          siteName: 'a'.repeat(65),
        },
      }),
    });

    expect(response.status).toBe(400);

    const payload = await response.json();
    const violation = payload?.error?.violations?.find(
      (item: { property?: string }) =>
        item.property === 'customization.siteName',
    );
    expect(violation).toBeTruthy();
  });

  test('shows an inline error for an invalid logo url and keeps the stored one', async ({
    page,
    adminSettingsPage,
  }) => {
    await gotoCustomization(page);

    await expect(async () => {
      await logoUrlInput(page).fill('not a url');
      const saved = page.waitForResponse(
        (response) =>
          response.url().endsWith('/api/settings') &&
          response.request().method() === 'POST',
        { timeout: 2000 },
      );
      await customizationForm(page)
        .getByRole('button', { name: 'Save Changes' })
        .click();
      await saved;
    }).toPass({ timeout: 15000 });

    await expect(adminSettingsPage.fieldError(logoUrlInput(page))).toHaveText(
      'Invalid logo URL',
    );
    await expect(adminSettingsPage.toastMessages()).toHaveCount(0);

    await page.reload();
    await expect(logoUrlInput(page)).toHaveValue(DEFAULT_CUSTOMIZATION.logoUrl);
  });

  test('uploads a logo file and serves it from the branding endpoint', async ({
    page,
  }) => {
    await gotoCustomization(page);

    const fileInput = customizationForm(page).locator('input[type="file"]');

    await expect(async () => {
      const uploaded = page.waitForResponse(
        (response) =>
          response.url().includes('/api/settings/customization/logo') &&
          response.request().method() === 'POST',
        { timeout: 2000 },
      );
      await fileInput.setInputFiles([]);
      await fileInput.setInputFiles(PIXEL_PNG);
      expect((await uploaded).ok()).toBe(true);
    }).toPass({ timeout: 15000 });

    await expect(logoUrlInput(page)).toHaveValue(BRANDING_LOGO_URL);

    await saveCustomization(page);

    const brandLogo = page.getByAltText('Slink').first();
    await expect(brandLogo).toHaveAttribute('src', BRANDING_LOGO_URL);

    const src = await brandLogo.getAttribute('src');
    const logoResponse = await page.request.get(String(src));
    expect(logoResponse.status()).toBe(200);
  });

  test('sends its own cache headers with a logo that renews a session', async ({
    baseURL,
    page,
    signIn,
  }) => {
    const uploaded = await page.request.post(
      '/api/settings/customization/logo',
      {
        headers: { origin: baseURL! },
        multipart: { file: createReadStream(PIXEL_PNG) },
      },
    );
    const { url } = await uploaded.json();
    const user = unique('renew-logo');
    await provisionUser(user);
    const visitor = await signIn(user);
    expireToken((await sessionId(visitor))!);

    const renewal = await visitor.request.get(url);
    expect(renewal.status()).toBe(200);
    expect(renewal.headers()['set-cookie']).toContain('sessionId=');
    expect(renewal.headers()['cache-control']).toBe('private, no-store');

    const plain = await visitor.request.get(url);
    expect(plain.headers()['set-cookie']).toBeUndefined();
    expect(plain.headers()['cache-control']).toContain('public');
  });

  test('falls back to the default favicon when the logo url is unreachable', async ({
    page,
    api,
  }) => {
    await api.settings.updateSettings('customization', {
      ...DEFAULT_CUSTOMIZATION,
      logoUrl: 'https://localhost:1/logo.png',
    });

    await gotoCustomization(page);

    const brandLogo = page.getByAltText('Slink').first();
    await expect(brandLogo).toHaveAttribute('src', '/favicon.svg');
  });

  test('retries a failed inline site name reset from its confirmation', async ({
    api,
    page,
  }) => {
    const siteName = 'Temporary Name';
    await api.settings.updateSettings('customization', {
      ...DEFAULT_CUSTOMIZATION,
      siteName,
    });
    await gotoCustomization(page);
    await expect(siteNameInput(page)).toHaveValue(siteName);

    const row = siteNameItem(page);
    const resetTrigger = row.getByLabel('Reset to default value');
    const confirmButton = row.getByRole('button', { name: 'Confirm' });

    await expect(async () => {
      await resetTrigger.click();
      await expect(confirmButton).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 15000 });
    const submission = () =>
      page.waitForResponse(
        (response) =>
          response.url().endsWith('/api/settings') &&
          response.request().method() === 'POST',
      );
    await page.route(
      '**/api/settings',
      (route) =>
        route.fulfill({
          status: 503,
          json: { message: 'Temporary settings failure' },
        }),
      { times: 1 },
    );
    const failed = submission();
    await confirmButton.click();
    expect((await failed).status()).toBe(503);
    await expect(confirmButton).toBeEnabled();
    await expect(
      page.getByRole('link', { name: siteName, exact: true }).first(),
    ).toBeVisible();

    const saved = submission();
    const reloaded = page.waitForEvent('load');
    await confirmButton.click();
    expect((await saved).ok()).toBe(true);
    await reloaded;
    await expect(confirmButton).toBeHidden();

    await expect(siteNameInput(page)).toHaveValue(
      DEFAULT_CUSTOMIZATION.siteName,
    );
  });

  test('a failed site name reset restores the editor after switching settings tabs', async ({
    api,
    hold,
    page,
  }) => {
    const siteName = 'Saved Before Reset';
    await api.settings.updateSettings('customization', {
      ...DEFAULT_CUSTOMIZATION,
      siteName,
    });
    await gotoCustomization(page);
    await expect(siteNameInput(page)).toHaveValue(siteName);
    const row = siteNameItem(page);
    await row.getByLabel('Reset to default value').click();
    const confirm = row.getByRole('button', { name: 'Confirm', exact: true });

    const reset = await hold('**/api/settings', 'POST');
    await confirm.click();
    await reset.started;
    const document = await page.evaluate(() => performance.timeOrigin);
    await page
      .locator('a[href="/admin/settings/security"]:visible')
      .first()
      .click();
    await expect(page).toHaveURL(/\/admin\/settings\/security$/);
    await expect(siteNameInput(page)).toBeHidden();

    const failed = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/settings') &&
        response.request().method() === 'POST',
    );
    reset.release((route) =>
      route.fulfill({
        status: 503,
        json: { message: 'Temporary settings failure' },
      }),
    );
    const response = await failed;
    expect(response.status()).toBe(503);
    await response.finished();

    await page
      .locator('a[href="/admin/settings/customization"]:visible')
      .first()
      .click();
    await expect(page).toHaveURL(/\/admin\/settings\/customization$/);
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(document);
    await expect(siteNameInput(page)).toHaveValue(siteName);
  });
});
