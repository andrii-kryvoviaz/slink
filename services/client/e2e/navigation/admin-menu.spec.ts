import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';

import { expect, test } from '../fixtures/auth.fixture';

test.describe('Admin navigation', () => {
  test.describe('as admin user', () => {
    test('shows the Administration group in the sidebar', async ({ page }) => {
      await page.goto('/');

      await expect(page.getByRole('link', { name: 'Dashboard' })).toBeVisible();
      await expect(page.getByRole('link', { name: 'Users' })).toBeVisible();
    });
  });

  test.describe('as regular user', () => {
    test('hides admin navigation for a non-admin user', async ({ browser }) => {
      const member = unique('member');
      await provisionUser(member);
      const context = await signInContext(browser, member);

      try {
        const page = await context.newPage();

        await page.goto('/');
        await expect(page.getByRole('link', { name: 'Explore' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Dashboard' })).toHaveCount(
          0,
        );
        await expect(page.getByRole('link', { name: 'Users' })).toHaveCount(0);
      } finally {
        await context.close();
      }
    });
  });
});
