import type { Browser, BrowserContext, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { Locale } from '../helpers/Locale';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { PreferencesPage } from '../pages/PreferencesPage';

async function open(browser: Browser, baseURL: string | undefined) {
  const account = unique('late-locale');
  const api = await provisionUser(account);
  const signed = await signInContext(browser, account);
  const context = await browser.newContext({
    baseURL,
    storageState: await signed.storageState(),
    serviceWorkers: 'block',
  });
  await signed.close();
  const page = await context.newPage();
  return { context, page, locale: new Locale(page, api) };
}

test('a late account language load cannot translate the guest after expiry', async ({
  browser,
  baseURL,
}) => {
  const { context, page } = await open(browser, baseURL);
  const held = Promise.withResolvers<void>();
  const captured = Promise.withResolvers<string>();
  let pending = true;
  await page.route('**/_app/immutable/chunks/*.js', async (route) => {
    const response = await route.fetch();
    const body = await response.text();
    if (pending && body.includes('Einstellungen')) {
      pending = false;
      captured.resolve(route.request().url());
      await held.promise;
    }
    await route.fulfill({ response, body });
  });
  try {
    const preferences = new PreferencesPage(page);
    await preferences.goto();
    await expect(preferences.heading).toBeVisible();
    await preferences.selectLocale('de');
    await preferences.save();
    const catalog = await captured.promise;
    await context.clearCookies({ name: 'sessionId' });
    await context.clearCookies({ name: 'refreshToken' });
    await page.locator('a[href="/history"]').first().click();
    await expect(page.locator('header a[href="/profile/login"]')).toBeVisible();
    const heading = page.getByRole('heading', { name: 'Welcome back' });
    await expect(heading).toBeVisible();
    const completed = page.waitForResponse(catalog);
    held.resolve();
    await (await completed).finished();
    await page.locator('header a[href="/profile/login"]').focus();
    await page.evaluate(
      () =>
        new Promise<void>((resolve) => requestAnimationFrame(() => resolve())),
    );
    await expect(heading).toBeVisible();
    expect(
      (await context.cookies()).find(({ name }) => name === 'settings.locale')
        ?.value,
    ).not.toBe('de');
  } finally {
    held.resolve();
    await context.close();
  }
});

test('a late save result leaves the destination page without a preferences toast', async ({
  browser,
  baseURL,
}) => {
  const { context, page } = await open(browser, baseURL);
  const held = Promise.withResolvers<void>();
  const captured = Promise.withResolvers<void>();
  await page.route('**/preferences?*/updatePreferences', async (route) => {
    const response = await route.fetch();
    captured.resolve();
    await held.promise;
    await route.fulfill({ response });
  });

  try {
    const preferences = new PreferencesPage(page);
    await preferences.goto();
    await expect(preferences.heading).toBeVisible();
    await preferences.selectTheme('nord');
    await preferences.saveButton.click();
    await captured.promise;

    await page.locator('a[href="/history"]:visible').first().click();
    await expect(page).toHaveURL(/\/history$/);
    await expect(preferences.heading).toBeHidden();

    const completed = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        response.url().includes('?/updatePreferences'),
    );
    held.resolve();
    expect((await (await completed).json()).type).toBe('success');
    await page.goBack();
    await expect(preferences.themeTrigger).toHaveText('Nord');
    await expect(
      page.getByText('Preferences updated successfully', { exact: true }),
    ).toHaveCount(0);
  } finally {
    held.resolve();
    await context.close();
  }
});

test.describe('Locale preference', () => {
  let context: BrowserContext;
  let page: Page;
  let preferencesPage: PreferencesPage;
  let localeHelper: Locale;

  test.beforeAll(async ({ browser }) => {
    const account = unique('locale');
    const api = await provisionUser(account);

    context = await signInContext(browser, account);
    page = await context.newPage();
    preferencesPage = new PreferencesPage(page);
    localeHelper = new Locale(page, api);
  });

  test.afterAll(async () => {
    await context?.close();
  });

  test.beforeEach(async () => {
    await localeHelper.reset();
  });

  test.afterEach(async () => {
    await localeHelper.reset();
  });

  test('changing the display language translates the UI and persists', async () => {
    await preferencesPage.goto();
    await expect(preferencesPage.heading).toBeVisible();

    await preferencesPage.selectLocale('de');
    await preferencesPage.save();

    await expect(
      page.getByRole('heading', { name: 'Einstellungen' }),
    ).toBeVisible();

    await expect.poll(() => localeHelper.read()).toBe('de');

    await page.reload();
    await expect(
      page.getByRole('heading', { name: 'Einstellungen' }),
    ).toBeVisible();
  });
});
