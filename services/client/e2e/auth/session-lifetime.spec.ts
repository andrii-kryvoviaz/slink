import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { expireToken, sessionId } from '../helpers/renewal';
import { live } from '../helpers/ssr';
import { HistoryPage } from '../pages/HistoryPage';

const EXPECTED_TTL_SECONDS = 1209600;
const TOLERANCE_SECONDS = 3600;

test.describe('Session lifetime', { tag: '@anonymous' }, () => {
  const persistentCookies = ['refreshToken', 'sessionId'];

  const expectPersistent = async (page: Page) => {
    const cookies = await page.context().cookies();

    for (const name of persistentCookies) {
      const cookie = cookies.find((candidate) => candidate.name === name);

      expect(cookie, `expected ${name} cookie to be set`).toBeDefined();
      expect(cookie!.expires).not.toBe(-1);
      expect(cookie!.httpOnly).toBe(true);
      expect(cookie!.sameSite).toBe('Lax');

      const remaining = cookie!.expires - Date.now() / 1000;
      expect(Math.abs(remaining - EXPECTED_TTL_SECONDS)).toBeLessThanOrEqual(
        TOLERANCE_SECONDS,
      );
    }
  };

  const age = async (page: Page) => {
    const context = page.context();
    const expires = Date.now() / 1000 + TOLERANCE_SECONDS;
    const cookies = await context.cookies();

    await context.addCookies(cookies.map((cookie) => ({ ...cookie, expires })));
    expireToken((await sessionId(page))!);
  };

  test('auth cookies persist for the configured session lifetime', async ({
    loginPage,
    testUser,
  }) => {
    await loginPage.login(testUser.username, testUser.password);
    await loginPage.page.waitForURL(
      (url) => !url.pathname.startsWith('/profile/login'),
      { timeout: 30000 },
    );

    await expectPersistent(loginPage.page);
  });

  test('auth cookies start a new lifetime when a browser request renews the session', async ({
    signIn,
  }) => {
    const user = unique('lifetime-request');
    await provisionUser(user);
    const page = await signIn(user);
    await page.goto('/help/faq');
    await live(page);
    await age(page);

    const refreshed = await page.evaluate(async () => {
      const response = await fetch('/api/user');

      return response.headers.has('x-auth-refreshed');
    });

    expect(refreshed).toBe(true);
    await expectPersistent(page);
  });

  test('auth cookies start a new lifetime when a full page load renews the session', async ({
    signIn,
  }) => {
    const user = unique('lifetime-load');
    await provisionUser(user);
    const page = await signIn(user);
    await age(page);

    await page.goto(HistoryPage.URL);

    await expect(page).toHaveURL(HistoryPage.URL);
    await expectPersistent(page);
  });
});
