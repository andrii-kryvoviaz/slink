import type { BrowserContext, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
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
    test.describe.configure({ mode: 'serial' });

    let context: BrowserContext;
    let page: Page;

    test.beforeAll(async ({ browser }) => {
      const account = unique('access');
      await provisionUser(account);

      context = await signInContext(browser, account);
      page = await context.newPage();
    });

    test.afterAll(async () => {
      await context?.close();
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

    test('forbids an admin route', async () => {
      const response = await page.goto(routes.admin);

      expect(response?.status()).toBe(403);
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
