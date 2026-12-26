import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { live } from '../helpers/ssr';
import { ExplorePage } from '../pages/ExplorePage';
import { HistoryPage } from '../pages/HistoryPage';
import { LoginPage } from '../pages/LoginPage';

const routes = {
  open: ExplorePage.URL,
  signed: HistoryPage.URL,
  guest: LoginPage.URL,
  admin: '/admin/dashboard',
} as const;

test.describe('Route access', () => {
  test.describe('signed out', { tag: '@anonymous' }, () => {
    test('renders an open route', async ({ page }) => {
      await page.goto(routes.open);

      await expect(page).toHaveURL(/\/explore$/);
      await expect(page).toHaveTitle('Explore Gallery | Slink');
    });

    test('sends a signed route to login', async ({ page, loginPage }) => {
      await page.goto(routes.signed);

      await expect(page).toHaveURL(/\/profile\/login/);
      await expect(loginPage.heading).toBeVisible();
    });

    test('sends every signed route to login', async ({ request }) => {
      for (const route of ['/history', '/collections', '/shares']) {
        const response = await request.get(route, { maxRedirects: 0 });

        expect(response.status(), route).toBe(302);
        expect(response.headers()['location'], route).toMatch(
          /^\/profile\/login/,
        );
      }
    });

    test('renders a guest route', async ({ page, loginPage }) => {
      await page.goto(routes.guest);

      await expect(page).toHaveURL(/\/profile\/login$/);
      await expect(loginPage.heading).toBeVisible();
    });

    test('sends an admin route to login', async ({ page, loginPage }) => {
      await page.goto(routes.admin);

      await expect(page).toHaveURL(/\/profile\/login/);
      await expect(loginPage.heading).toBeVisible();
    });
  });

  test.describe('signed in as a regular user', () => {
    let page: Page;

    test.beforeEach(async ({ signIn }) => {
      const account = unique('access');
      await provisionUser(account);

      page = await signIn(account);
    });

    test('renders an open route', async () => {
      await page.goto(routes.open);

      await expect(page).toHaveURL(/\/explore$/);
      await expect(page).toHaveTitle('Explore Gallery | Slink');
    });

    test('renders a signed route', async () => {
      await page.goto(routes.signed);

      await expect(page).toHaveURL(/\/history$/);
      await expect(new HistoryPage(page).heading).toBeVisible();
    });

    test('sends a guest route to the profile', async () => {
      await page.goto(routes.guest);

      await expect(page).toHaveURL(/\/profile$/);
      await expect(
        page.getByRole('heading', { name: 'Profile Settings' }),
      ).toBeVisible();
    });

    test('hides an admin route', async () => {
      const response = await page.goto(routes.admin);

      expect(response?.status()).toBe(404);
    });

    test('forbids the info page of an image of another user on every load', async ({
      api,
    }) => {
      const imageId = await api.content.uploadImage({ isPublic: true });

      const responses = await Promise.all(
        Array.from({ length: 12 }, () => page.request.get(`/info/${imageId}`)),
      );

      expect(responses.map((response) => response.status())).toEqual(
        Array(12).fill(403),
      );
    });

    test('hides an admin route on client navigation', async () => {
      await page.goto(routes.signed);
      await live(page);

      await page.evaluate((href) => {
        const link = document.createElement('a');
        link.href = href;
        document.body.append(link);
        link.click();
      }, routes.admin);

      await expect(
        page.getByRole('heading', { name: '404', exact: true }),
      ).toBeVisible();
      await expect(page).not.toHaveTitle('Dashboard | Slink');
    });

    test('sends a guest route to the profile on client navigation', async () => {
      await page.goto(routes.signed);
      await live(page);

      await page.evaluate((href) => {
        const link = document.createElement('a');
        link.href = href;
        document.body.append(link);
        link.click();
      }, routes.guest);

      await expect(page).toHaveURL(/\/profile$/);
      await expect(
        page.getByRole('heading', { name: 'Profile Settings' }),
      ).toBeVisible();
    });
  });

  test.describe('signed in as an admin', () => {
    test('renders an admin route', async ({ page }) => {
      const response = await page.goto(routes.admin);

      expect(response?.status()).toBe(200);
      await expect(page).toHaveURL(/\/admin\/dashboard$/);
      await expect(page).toHaveTitle('Dashboard | Slink');
    });
  });
});
