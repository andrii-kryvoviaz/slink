import { expect, test } from '../fixtures/auth.fixture';

test.describe('Session expiry', () => {
  const protectedRoutes = ['/history', '/profile'];

  test('drops account settings when all authentication cookies expire', async ({
    page,
  }) => {
    await page.goto('/history');
    const sidebar = page.locator('[data-slot="sidebar"][data-state]');
    if ((await sidebar.getAttribute('data-state')) === 'expanded') {
      await page.locator('[data-slot="sidebar-trigger"]').click();
    }
    await expect(sidebar).toHaveAttribute('data-state', 'collapsed');
    await expect
      .poll(
        async () =>
          (await page.context().cookies()).find(
            ({ name }) => name === 'settings.sidebar',
          )?.value,
      )
      .toContain('false');
    await page.context().clearCookies({ name: 'sessionId' });
    await page.context().clearCookies({ name: 'refreshToken' });
    expect(
      (await page.context().cookies()).some(
        ({ name }) => name === 'settings.sidebar',
      ),
    ).toBe(true);

    await page.goto('/profile/login');
    await expect(
      page.getByRole('heading', { name: 'Welcome back' }),
    ).toBeVisible();
    expect(
      (await page.context().cookies()).some(
        ({ name }) => name === 'settings.sidebar',
      ),
    ).toBe(false);
  });

  for (const route of protectedRoutes) {
    test(`clearing all auth cookies redirects ${route} to login`, async ({
      page,
    }) => {
      await page.context().clearCookies();

      await page.goto(route);

      await expect(page).toHaveURL(/\/profile\/login/);
      await expect(
        page.getByRole('heading', { name: 'Welcome back' }),
      ).toBeVisible();
    });
  }

  test('clearing only sessionId still redirects to login', async ({ page }) => {
    await page.context().clearCookies({ name: 'sessionId' });

    const cookies = await page.context().cookies();
    expect(cookies.some((cookie) => cookie.name === 'sessionId')).toBe(false);
    expect(cookies.some((cookie) => cookie.name === 'refreshToken')).toBe(true);

    await page.goto('/history');

    await expect(page).toHaveURL(/\/profile\/login/);
    await expect(
      page.getByRole('heading', { name: 'Welcome back' }),
    ).toBeVisible();
  });
});
