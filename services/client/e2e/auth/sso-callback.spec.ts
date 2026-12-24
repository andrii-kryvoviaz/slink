import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { logOut } from '@e2e/helpers/session';
import { LoginPage } from '@e2e/pages/LoginPage';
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

test.describe('SSO account link', { tag: '@anonymous' }, () => {
  function linkPath(id: string) {
    return `/profile/sso/link/${id}`;
  }

  function linkCookie(id: string) {
    return `sso_link_${id}`;
  }

  async function open(page: Page, baseURL: string | undefined) {
    const id = randomBytes(8).toString('hex');
    const token = randomBytes(32).toString('hex');
    const email = `owner-${id}@local.test`;
    await page.context().addCookies([
      {
        name: linkCookie(id),
        value: encodeURIComponent(JSON.stringify({ token, email })),
        url: baseURL,
        httpOnly: true,
        sameSite: 'Lax',
      },
    ]);
    await page.goto(linkPath(id));
    await expect(
      page.getByRole('heading', { name: 'Link your account' }),
    ).toBeVisible();

    return { id, token, email };
  }

  async function links(page: Page) {
    const cookies = await page.context().cookies();

    return cookies
      .map(({ name }) => name)
      .filter((name) => /^(__Host-)?sso_link/.test(name));
  }

  async function errors(page: Page) {
    const cookies = await page.context().cookies();

    return cookies.filter(({ name }) => name === 'sso_error');
  }

  async function expectHome(page: Page) {
    await expect(page).toHaveURL(
      ({ pathname }) => !pathname.startsWith('/profile'),
    );
    expect(await sessions(page)).toHaveLength(1);
    expect(await errors(page)).toEqual([]);
  }

  function passwordInput(page: Page) {
    return page.getByLabel('Password', { exact: true });
  }

  function linkButton(page: Page) {
    return page.getByRole('button', { name: 'Link and continue' });
  }

  function cancelButton(page: Page) {
    return page.getByRole('button', { name: 'Cancel and go back to sign in' });
  }

  test('the page without a pending link asks to start again', async ({
    page,
    loginPage,
  }) => {
    await page.goto(linkPath(randomBytes(8).toString('hex')));

    await expectLogin(page, loginPage, RESTART);
  });

  test('the page never contains the pending link token', async ({
    page,
    baseURL,
  }) => {
    const { token, email } = await open(page, baseURL);

    expect(await page.content()).not.toContain(token);
    expect(page.url()).not.toContain(token);
    expect(page.url()).not.toContain(encodeURIComponent(email));
  });

  test('an empty password shows an error on the page and keeps the pending link', async ({
    page,
    baseURL,
  }) => {
    const { id } = await open(page, baseURL);

    await linkButton(page).click();

    await expect(
      page.getByText('This value should not be blank.'),
    ).toBeVisible();
    await expect(page).toHaveURL((url) => url.pathname === linkPath(id));
    expect(await links(page)).toEqual([linkCookie(id)]);
  });

  test('a pending link the API does not know asks to start again', async ({
    page,
    loginPage,
    baseURL,
  }) => {
    await open(page, baseURL);

    await passwordInput(page).fill('E2eTest123!');
    await linkButton(page).click();

    await expectLogin(page, loginPage, RESTART);
    expect(await links(page)).toEqual([]);
  });

  test('cancel drops the pending link', async ({
    page,
    loginPage,
    baseURL,
  }) => {
    await open(page, baseURL);

    await cancelButton(page).click();

    await expect(page).toHaveURL((url) => url.pathname === '/profile/login');
    await expect(loginPage.heading).toBeVisible();
    await expect(page.getByText(RESTART)).toHaveCount(0);
    expect(await links(page)).toEqual([]);
  });

  test('two pending links in two tabs stay apart', async ({
    page,
    loginPage,
    baseURL,
  }) => {
    const first = await open(page, baseURL);
    const other = await page.context().newPage();
    const second = await open(other, baseURL);

    for (const [tab, own, foreign] of [
      [page, first, second],
      [other, second, first],
    ] as const) {
      await tab.reload();
      await expect(tab.getByText(own.email)).toBeVisible();
      await expect(tab.getByText(foreign.email)).toHaveCount(0);
    }

    await cancelButton(page).click();
    await expect(loginPage.heading).toBeVisible();

    expect(await links(page)).toEqual([linkCookie(second.id)]);
    await other.reload();
    await expect(other.getByText(second.email)).toBeVisible();
  });

  test('a signed-in user without a pending link gets no error, now or after signing out', async ({
    signIn,
    baseURL,
  }) => {
    const user = unique('sso-link-back');
    await provisionUser(user);
    const page = await signIn(user);

    await page.goto(linkPath(randomBytes(8).toString('hex')));
    await expectHome(page);

    const { id } = await open(page, baseURL);
    await passwordInput(page).fill('E2eTest123!');
    await page.context().clearCookies({ name: linkCookie(id) });
    await linkButton(page).click();
    await expectHome(page);

    await logOut(page);
    await expect(new LoginPage(page).heading).toBeVisible();
    await expect(page.getByText(RESTART)).toHaveCount(0);
  });

  test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('the password can be sent', async ({ page, loginPage, baseURL }) => {
      await open(page, baseURL);

      await passwordInput(page).fill('E2eTest123!');
      await linkButton(page).click();

      await expectLogin(page, loginPage, RESTART);
      expect(await links(page)).toEqual([]);
    });
  });
});
