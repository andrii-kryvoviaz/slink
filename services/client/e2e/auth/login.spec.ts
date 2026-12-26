import { expect, test } from '../fixtures/auth.fixture';
import { live } from '../helpers/ssr';

test.describe('Login', { tag: '@anonymous' }, () => {
  test('logs in with valid credentials', async ({ loginPage, testUser }) => {
    await loginPage.login(testUser.username, testUser.password);
    await loginPage.page.waitForURL(
      (url) => !url.pathname.startsWith('/profile/login'),
      { timeout: 30000 },
    );
  });

  test('rejects login for invalid credentials', async ({ loginPage }) => {
    const response = await loginPage.login('wrong@user.com', 'wrongpassword');
    await loginPage.expectRejected(response);
    await expect(loginPage.toastMessages()).toHaveText([
      'Invalid credentials. Please check your username/email and password and try again.',
    ]);
  });

  test('shows the rejection toast when submitted before hydration', async ({
    loginPage,
    hold,
    page,
  }) => {
    const { release } = await hold();
    await loginPage.goto();
    const response = await loginPage.enter('wrong@user.com', 'wrongpassword');
    release();

    await live(page);
    await loginPage.expectRejected(response);
  });

  test('shows validation errors for empty fields', async ({ loginPage }) => {
    await loginPage.goto();
    await loginPage.heading.waitFor({ state: 'visible' });
    await loginPage.submitButton.click();
    await expect(loginPage.page).toHaveURL(/\/profile\/login/);
    await expect(loginPage.fieldError(loginPage.usernameInput)).toHaveText(
      'This value should not be blank.',
    );
    await expect(loginPage.fieldError(loginPage.passwordInput)).toHaveText(
      'This value should not be blank.',
    );
  });

  test('navigates to signup page from login page', async ({ page }) => {
    await page.goto('/profile/login');

    const signUpLink = page.getByRole('link', { name: 'Sign Up' });
    await expect(signUpLink).toBeVisible();
    await signUpLink.click();
    await expect(page).toHaveURL(/\/profile\/signup/);
  });
});
