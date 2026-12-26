import { expect, test } from '../fixtures/auth.fixture';
import { Locale } from '../helpers/Locale';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { PreferencesPage } from '../pages/PreferencesPage';

test('a late account language load cannot translate the guest after expiry', async ({
  signIn,
}) => {
  const account = unique('late-locale');
  await provisionUser(account);
  const page = await signIn(account);
  const context = page.context();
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
});

test('a late save result leaves the destination page without a preferences toast', async ({
  hold,
  signIn,
}) => {
  const account = unique('late-save');
  await provisionUser(account);
  const page = await signIn(account);
  const save = await hold('**/preferences?*/updatePreferences', 'POST', {
    page,
    fetched: true,
  });

  const preferences = new PreferencesPage(page);
  await preferences.goto();
  await expect(preferences.heading).toBeVisible();
  await preferences.selectTheme('nord');
  await preferences.saveButton.click();
  await save.started;

  await page.locator('a[href="/history"]:visible').first().click();
  await expect(page).toHaveURL(/\/history$/);
  await expect(preferences.heading).toBeHidden();

  const completed = page.waitForResponse(
    (response) =>
      response.request().method() === 'POST' &&
      response.url().includes('?/updatePreferences'),
  );
  save.release();
  expect((await (await completed).json()).type).toBe('success');
  await page.goBack();
  await expect(preferences.themeTrigger).toHaveText('Nord');
  await expect(
    page.getByText('Preferences updated successfully', { exact: true }),
  ).toHaveCount(0);
});

test('changing the display language translates the UI and persists', async ({
  signIn,
}) => {
  const account = unique('locale');
  const api = await provisionUser(account);
  const page = await signIn(account);
  const preferences = new PreferencesPage(page);
  const heading = page.getByRole('heading', { name: 'Einstellungen' });
  await preferences.goto();
  await expect(preferences.heading).toBeVisible();

  await preferences.selectLocale('de');
  await preferences.save();

  await expect(heading).toBeVisible();
  await expect.poll(() => new Locale(page, api).read()).toBe('de');

  await page.reload();
  await expect(heading).toBeVisible();
});
