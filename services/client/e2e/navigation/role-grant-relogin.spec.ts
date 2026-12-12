import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { ensureUser, grantRole } from '../helpers/provisioning';
import { LoginPage } from '../pages/LoginPage';

test.describe(
  'Role grant reflected after re-login',
  { tag: '@anonymous' },
  () => {
    test.describe.configure({ mode: 'serial' });

    test('hides the admin group until the user logs in again', async ({
      browser,
    }) => {
      const user = unique('rolegrant');
      ensureUser({ ...user, active: true });

      const context = await browser.newContext({ storageState: undefined });
      const page = await context.newPage();
      const loginPage = new LoginPage(page);
      const history = page.getByRole('link', { name: 'History', exact: true });

      await loginPage.login(user.username, user.password);
      await page.waitForURL(
        (url) => !url.pathname.startsWith('/profile/login'),
        { timeout: 30000 },
      );

      await expect(history).toBeVisible();
      await expect(page.getByRole('link', { name: 'Dashboard' })).toHaveCount(
        0,
      );
      await expect(page.getByRole('link', { name: 'Users' })).toHaveCount(0);

      grantRole(user.email, 'ROLE_ADMIN');

      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(history).toBeVisible();
      await expect(page.getByRole('link', { name: 'Dashboard' })).toHaveCount(
        0,
      );
      await expect(page.getByRole('link', { name: 'Users' })).toHaveCount(0);

      await page.evaluate(() => {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '/profile/logout';
        document.body.appendChild(form);
        form.requestSubmit();
      });
      await expect(page).toHaveURL(/\/profile\/login/);

      await loginPage.login(user.username, user.password);
      await page.waitForURL(
        (url) => !url.pathname.startsWith('/profile/login'),
        { timeout: 30000 },
      );

      await expect(page.getByRole('link', { name: 'Dashboard' })).toBeVisible();
      await expect(page.getByRole('link', { name: 'Users' })).toBeVisible();

      await context.close();
    });
  },
);
