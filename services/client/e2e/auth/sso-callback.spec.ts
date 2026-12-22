import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { LoginPage } from '@e2e/pages/LoginPage';
import type { Page } from '@playwright/test';
import { createHash, randomBytes, randomUUID } from 'node:crypto';

const RESTART = 'Sign-in could not be completed. Please start again.';
const DENIED = 'Sign-in was cancelled or refused by the provider.';

function cookieName(state: string) {
  const id = createHash('sha256').update(state).digest('hex').slice(0, 16);

  return `sso_verifier_${id}`;
}

async function plant(page: Page, baseURL: string | undefined, state: string) {
  await page.context().addCookies([
    {
      name: cookieName(state),
      value: randomBytes(32).toString('hex'),
      url: baseURL,
      httpOnly: true,
      sameSite: 'Lax',
    },
  ]);
}

async function verifiers(page: Page) {
  const cookies = await page.context().cookies();

  return cookies
    .map(({ name }) => name)
    .filter((name) => /^(__Host-)?sso_verifier_/.test(name));
}

async function sessions(page: Page) {
  const cookies = await page.context().cookies();

  return cookies.filter(({ name }) => name === 'sessionId');
}

async function callback(page: Page, params: Record<string, string>) {
  await page.goto(`/profile/sso/callback?${new URLSearchParams(params)}`);
}

async function expectLogin(page: Page, loginPage: LoginPage, message: string) {
  await expect(page).toHaveURL((url) => url.pathname === '/profile/login');
  await expect(loginPage.heading).toBeVisible();
  await expect(page.getByText(message)).toBeVisible();
  expect(await sessions(page)).toEqual([]);
}

test.describe('SSO callback binding', { tag: '@anonymous' }, () => {
  test('a callback without a verifier cookie asks to start again', async ({
    page,
    loginPage,
  }) => {
    await callback(page, { code: 'code', state: randomUUID() });

    await expectLogin(page, loginPage, RESTART);
    expect(await verifiers(page)).toEqual([]);
  });

  test('a callback with the cookie of another login asks to start again', async ({
    page,
    loginPage,
    baseURL,
  }) => {
    const other = randomUUID();
    await plant(page, baseURL, other);

    await callback(page, { code: 'code', state: randomUUID() });

    await expectLogin(page, loginPage, RESTART);
    expect(await verifiers(page)).toEqual([cookieName(other)]);
  });

  test('a callback without a state asks to start again', async ({
    page,
    loginPage,
  }) => {
    await callback(page, { code: 'code' });

    await expectLogin(page, loginPage, RESTART);
    expect(await verifiers(page)).toEqual([]);
  });

  test('a provider error consumes the verifier cookie of its login', async ({
    page,
    loginPage,
    baseURL,
  }) => {
    const state = randomUUID();
    await plant(page, baseURL, state);

    await callback(page, {
      error: 'access_denied',
      error_description: 'The user denied access',
      state,
    });

    await expectLogin(page, loginPage, DENIED);
    expect(await verifiers(page)).toEqual([]);
  });

  test('a provider error never shows its description', async ({
    page,
    loginPage,
  }) => {
    const description = 'Your account is locked, call +1 555 0100 to unlock';

    await callback(page, {
      error: 'server_error',
      error_description: description,
      state: randomUUID(),
    });

    await expectLogin(page, loginPage, RESTART);
    await expect(page.getByText(description)).toHaveCount(0);
  });

  test('a callback for a login the API does not know consumes its cookie', async ({
    page,
    loginPage,
    baseURL,
  }) => {
    const state = randomUUID();
    await plant(page, baseURL, state);

    await callback(page, { code: 'code', state });

    await expectLogin(page, loginPage, RESTART);
    expect(await verifiers(page)).toEqual([]);
  });
});
