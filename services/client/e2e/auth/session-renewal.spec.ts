import type { Page } from '@playwright/test';
import { setTimeout as sleep } from 'node:timers/promises';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import { HttpClient } from '../helpers/api/HttpClient';
import { provisionUser } from '../helpers/provisioning';
import {
  duringSlowRenewal,
  expireToken,
  owner,
  prepareUpload,
  refreshTokens,
  renewSlowly,
  renewed,
  revocation,
  sendSlowly,
  sessionId,
} from '../helpers/renewal';
import { live } from '../helpers/ssr';
import { CollectionsPage } from '../pages/CollectionsPage';
import { HistoryPage } from '../pages/HistoryPage';
import { IntegrationsPage } from '../pages/IntegrationsPage';
import { LoginPage } from '../pages/LoginPage';
import { UploadPage } from '../pages/UploadPage';

function visits(page: Page) {
  const paths: string[] = [];
  page.on('framenavigated', (frame) => {
    if (frame === page.mainFrame()) paths.push(new URL(frame.url()).pathname);
  });

  return paths;
}

async function signInElsewhere({ username, password }: Account) {
  const signedIn = HttpClient.createForUser(username, password);
  await sleep(1000);

  return () => signedIn;
}

async function signOut(page: Page, { username }: Account) {
  await page.getByRole('button', { name: username }).click();
  await page.getByRole('menuitem', { name: 'Sign Out' }).click();
  await page.waitForURL(LoginPage.URL);
}

async function sessionCookies(page: Page) {
  const cookies = await page.context().cookies();

  return cookies
    .map(({ name }) => name)
    .filter((name) => ['sessionId', 'refreshToken'].includes(name));
}

const errors = (page: Page) =>
  page.locator('[data-sonner-toast][data-type="error"]');

test.describe('Session renewal', { tag: '@anonymous' }, () => {
  test('answers a request while the upload that renewed its session is still running', async ({
    signIn,
  }) => {
    const user = unique('renew-late');
    await provisionUser(user);
    const page = await signIn(user);
    const id = (await sessionId(page))!;
    const upload = await prepareUpload(page);
    expireToken(id);

    const pending = await sendSlowly(
      page,
      'POST',
      '/api/user/api-keys',
      Buffer.from(JSON.stringify({ name: 'e2e' })),
      { 'content-type': 'application/json' },
    );
    const running = await upload();
    await expect.poll(() => renewed(id)).toBe(true);

    const answer = await Promise.race([pending.finish(), sleep(5000)]);
    expect(answer?.statusCode, 'answer within 5 seconds').toBe(200);
    expect(answer?.headers['set-cookie']).toBeUndefined();

    const uploaded = await running.finish();
    expect(uploaded.statusCode).toBe(200);
    expect(uploaded.headers['set-cookie']?.join()).toContain('refreshToken=');

    await page.goto('/history');
    await expect(page).toHaveURL('/history');
  });

  test('renews an expired token once for parallel requests', async ({
    signIn,
  }) => {
    const user = unique('renew-many');
    await provisionUser(user);
    const page = await signIn(user);
    const id = (await sessionId(page))!;
    expireToken(id);

    const answers = await Promise.all(
      Array.from({ length: 8 }, () => page.request.get('/api/user')),
    );
    expect(answers.map((answer) => answer.status())).toEqual(
      Array(answers.length).fill(200),
    );
    expect(
      answers.filter((answer) => answer.headers()['x-auth-refreshed']),
    ).toHaveLength(1);

    expireToken(id);
    expect((await page.request.get('/api/user')).status()).toBe(200);
    await page.goto('/history');
    await expect(page).toHaveURL('/history');
  });

  test('stays signed in when an upload is cancelled after its session was renewed', async ({
    signIn,
  }) => {
    const user = unique('renew-cancel');
    const api = await provisionUser(user);
    const imageId = await api.content.uploadImage();
    const page = await signIn(user);
    const id = (await sessionId(page))!;

    const upload = await renewSlowly(page, id);
    upload.cancel();
    await sleep(1000);

    await page.goto(HistoryPage.URL);
    await expect(page).toHaveURL(HistoryPage.URL);

    expireToken(id);
    await page.goto(HistoryPage.URL);
    await expect(page).toHaveURL(HistoryPage.URL);
    await expect(page.locator(`img[src*="${imageId}"]`)).toBeVisible();
  });

  test('stays signed out when an upload that renewed the session answers after the sign-out', async ({
    signIn,
  }) => {
    const user = unique('renew-out');
    await provisionUser(user);
    const page = await signIn(user);
    const id = (await sessionId(page))!;
    const account = owner(id);
    const issued = refreshTokens(account);
    await page.goto(HistoryPage.URL);
    await live(page);

    const running = await renewSlowly(page, id);
    await signOut(page, user);
    expect(await sessionCookies(page)).toEqual([]);

    const late = await running.finish();
    expect(late.headers['set-cookie']).toBeUndefined();
    expect(await sessionCookies(page)).toEqual([]);
    expect((await page.request.get('/api/user')).status()).toBe(401);
    expect(refreshTokens(account)).toBe(issued - 1);
  });
});

test.describe(
  'Slow session renewal',
  { tag: ['@serial', '@anonymous'] },
  () => {
    test('a full page load waits and shows its data', async ({ signIn }) => {
      const user = unique('slow-load');
      const api = await provisionUser(user);
      const imageId = await api.content.uploadImage();
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      const thumbnail = page.locator(`img[src*="${imageId}"]`);
      const visited = visits(page);

      const { renewals } = await duringSlowRenewal(id, () =>
        page.goto(HistoryPage.URL),
      );

      await expect(thumbnail).toBeVisible();
      expect(visited).not.toContain(LoginPage.URL);
      expect(await renewals()).toBe(1);

      await page.reload();
      await expect(thumbnail).toBeVisible();
      await expect(page).toHaveURL(HistoryPage.URL);
    });

    test('a navigation inside the open page waits and succeeds', async ({
      signIn,
    }) => {
      const user = unique('slow-nav');
      await provisionUser(user);
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      await page.goto(HistoryPage.URL);
      await live(page);
      const visited = visits(page);

      const { renewals } = await duringSlowRenewal(id, async () => {
        await page
          .getByRole('link', { name: 'Collections', exact: true })
          .click();
        await page.waitForURL(CollectionsPage.URL);
      });

      await expect(new CollectionsPage(page).heading).toBeVisible();
      expect(visited).toEqual([CollectionsPage.URL]);
      await expect(errors(page)).toHaveCount(0);
      expect(await renewals()).toBe(1);
    });

    test('parallel uploads wait for one renewal and are stored once', async ({
      signIn,
    }) => {
      const user = unique('slow-batch');
      const api = await provisionUser(user);
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      const uploadPage = new UploadPage(page);
      await uploadPage.goto();
      await live(page);
      const visited = visits(page);
      const refreshed: string[] = [];
      page.on('response', (response) => {
        if (response.headers()['x-auth-refreshed'])
          refreshed.push(response.url());
      });

      const { renewals } = await duringSlowRenewal(id, () =>
        uploadPage.uploadMultipleImages(3),
      );

      await expect.poll(() => api.content.listHistoryIds()).toHaveLength(3);
      await expect(uploadPage.multiUploadHeading).toHaveText('Complete');
      await expect(errors(page)).toHaveCount(0);
      expect(visited).toEqual([]);
      expect(refreshed).toHaveLength(1);
      expect(await renewals()).toBe(1);
    });

    test('a new API key is created exactly once', async ({ signIn }) => {
      const user = unique('slow-key');
      await provisionUser(user);
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      const integrations = new IntegrationsPage(page);
      await integrations.goto();
      await integrations.openCreateDialog();
      await integrations.nameInput.fill('slow');

      const { renewals } = await duringSlowRenewal(id, async () => {
        await integrations.submitButton.click();
        await expect(integrations.createdKeyHeading).toBeVisible({
          timeout: 15000,
        });
      });

      await integrations.closeCreatedKeyDialog();
      await expect(integrations.card('slow')).toHaveCount(1);
      await expect(errors(page)).toHaveCount(0);
      const keys = await (await page.request.get('/api/user/api-keys')).json();
      expect(keys.data).toHaveLength(1);
      expect(await renewals()).toBe(1);
    });

    test('a request sent while the renewal is running waits for it', async ({
      signIn,
    }) => {
      const user = unique('slow-join');
      await provisionUser(user);
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      const second = await page.context().newPage();
      await second.goto('/help/faq');
      await live(second);

      const { result: joined, renewals } = await duringSlowRenewal(
        id,
        async () => {
          const loaded = page.goto(HistoryPage.URL);
          await sleep(1000);
          const [answer] = await Promise.all([
            second.evaluate(async () => {
              const started = performance.now();
              const response = await fetch('/api/user');

              return {
                status: response.status,
                refreshed: response.headers.has('x-auth-refreshed'),
                waited: performance.now() - started,
              };
            }),
            loaded,
          ]);

          return answer;
        },
      );

      expect(joined).toMatchObject({ status: 200, refreshed: false });
      expect(joined.waited).toBeGreaterThan(1500);
      await expect(page).toHaveURL(HistoryPage.URL);
      expect(await renewals()).toBe(1);
    });

    test('a sign-out during the renewal of a request keeps the browser signed out', async ({
      signIn,
    }) => {
      const user = unique('slow-out');
      await provisionUser(user);
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      const account = owner(id);
      const issued = refreshTokens(account);
      await page.goto(HistoryPage.URL);
      await live(page);
      const second = await page.context().newPage();
      await second.goto('/help/faq');
      await live(second);

      await duringSlowRenewal(id, async () => {
        const answered = second.evaluate(async () => {
          await fetch('/api/user');
        });
        await sleep(1000);
        await signOut(page, user);
        await answered;
      });

      expect(await sessionCookies(page)).toEqual([]);
      expect((await page.request.get('/api/user')).status()).toBe(401);
      expect(refreshTokens(account)).toBe(issued - 1);
    });

    test('a sign-out during the renewal of a full page load keeps the browser signed out', async ({
      signIn,
    }) => {
      const user = unique('slow-out-load');
      await provisionUser(user);
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      const account = owner(id);
      const issued = refreshTokens(account);
      const second = await page.context().newPage();
      await second.goto('/help/faq');
      await live(second);

      await duringSlowRenewal(id, async () => {
        const loaded = page.goto(HistoryPage.URL);
        await sleep(1000);
        await signOut(second, user);
        await loaded;
      });

      expect(await sessionCookies(page)).toEqual([]);
      expect((await page.request.get('/api/user')).status()).toBe(401);
      expect(refreshTokens(account)).toBe(issued - 1);
    });

    test('a renewal that is refused in the end leads to the login page once', async ({
      signIn,
    }) => {
      const user = unique('slow-refused');
      await provisionUser(user);
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      const visited = visits(page);

      await duringSlowRenewal(
        id,
        async () => {
          const rival = await signInElsewhere(user);
          await page.goto(HistoryPage.URL);
          await rival();
        },
        revocation(id),
      );

      await expect(new LoginPage(page).usernameInput).toBeVisible();
      await live(page);
      await sleep(1000);
      expect(visited.filter((path) => path === LoginPage.URL)).toHaveLength(1);
      await expect(page).toHaveURL(LoginPage.URL);
      const names = (await page.context().cookies()).map(({ name }) => name);
      expect(names).not.toContain('sessionId');
      expect(names).not.toContain('refreshToken');
    });

    test('a navigation whose renewal is refused leads to the login page once', async ({
      signIn,
    }) => {
      const user = unique('slow-refused-nav');
      await provisionUser(user);
      const page = await signIn(user);
      const id = (await sessionId(page))!;
      await page.goto(HistoryPage.URL);
      await live(page);
      const visited = visits(page);

      await duringSlowRenewal(
        id,
        async () => {
          const rival = await signInElsewhere(user);
          await page
            .getByRole('link', { name: 'Collections', exact: true })
            .click();
          await page.waitForURL(LoginPage.URL);
          await rival();
        },
        revocation(id),
      );

      await expect(new LoginPage(page).usernameInput).toBeVisible();
      await sleep(1000);
      expect(visited.filter((path) => path === LoginPage.URL)).toHaveLength(1);
      await expect(page).toHaveURL(LoginPage.URL);
      const names = (await page.context().cookies()).map(({ name }) => name);
      expect(names).not.toContain('sessionId');
      expect(names).not.toContain('refreshToken');
    });
  },
);
