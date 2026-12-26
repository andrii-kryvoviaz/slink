import { expect, test } from '../fixtures/auth.fixture';

test.describe('Signup', { tag: '@anonymous' }, () => {
  test('shows error for mismatched passwords', async ({ signupPage }) => {
    const suffix = Date.now();

    await signupPage.signup({
      username: `testuser${suffix}`,
      email: `testuser${suffix}@example.com`,
      password: 'TestPass123!',
      confirm: 'DifferentPass456!',
    });

    await expect(
      signupPage.page.getByText('Passwords do not match'),
    ).toBeVisible();
  });

  test('shows an inline error under every field of a blank form', async ({
    signupPage,
  }) => {
    await signupPage.goto();
    await signupPage.heading.waitFor({ state: 'visible' });
    await signupPage.submitButton.click();

    await expect(signupPage.fieldError(signupPage.usernameInput)).toHaveText(
      'This value should not be blank.',
    );
    await expect(signupPage.fieldError(signupPage.emailInput)).toHaveText(
      'This value should not be blank.',
    );
    await expect(signupPage.fieldError(signupPage.passwordInput)).toHaveText(
      'Password must be at least 8 characters long.',
    );
    await expect(
      signupPage.fieldError(signupPage.confirmPasswordInput),
    ).toHaveText('This value should not be blank.');
    await expect(signupPage.toastMessages()).toHaveCount(0);
  });

  test('rejects signup with duplicate username', async ({
    signupPage,
    testUser,
  }) => {
    const response = await signupPage.signup({
      username: testUser.username,
      email: `unique${Date.now()}@example.com`,
      password: 'TestPass123!',
      confirm: 'TestPass123!',
    });

    expect(response.status()).toBe(422);
    await expect(signupPage.fieldError(signupPage.usernameInput)).toHaveText(
      'Username already exist.',
    );
    await expect(signupPage.page).toHaveURL(/\/profile\/signup/);
  });

  test('navigates to login page when sign in link is clicked', async ({
    page,
  }) => {
    await page.goto('/profile/signup');

    const banner = page
      .getByText('Already have an account?')
      .locator('xpath=ancestor::*[3]');
    await banner.getByRole('link', { name: 'Sign In' }).click();
    await expect(page).toHaveURL(/\/profile\/login/);
  });

  test('shows the review page after signup and welcome aboard once approved', async ({
    signupPage,
    api,
  }) => {
    const suffix = Date.now();

    await signupPage.signup({
      username: `approve${suffix}`,
      email: `approve${suffix}@example.com`,
      password: 'TestPass123!',
      confirm: 'TestPass123!',
    });

    await expect(signupPage.page).toHaveURL(/\/profile\/awaiting-approval/);
    await expect(
      signupPage.page.getByRole('heading', { name: 'Review in Progress' }),
    ).toBeVisible();

    const accountRef = signupPage.page
      .getByText('Your Account Reference')
      .locator('xpath=ancestor::*[3]');
    const userId = await accountRef.getByRole('button').first().textContent();
    await api.users.changeUserStatus(userId!.trim(), 'active');

    await signupPage.page.reload();
    await expect(
      signupPage.page.getByRole('heading', { name: 'Welcome Aboard' }),
    ).toBeVisible();
  });

  test('sign in link on awaiting approval page navigates to login', async ({
    signupPage,
    awaitingApprovalPage,
  }) => {
    const suffix = Date.now();

    await signupPage.signup({
      username: `awaitlink${suffix}`,
      email: `awaitlink${suffix}@example.com`,
      password: 'TestPass123!',
      confirm: 'TestPass123!',
    });

    await expect(signupPage.page).toHaveURL(/\/profile\/awaiting-approval/);
    await awaitingApprovalPage.signInLink.click();
    await expect(signupPage.page).toHaveURL(/\/profile\/login/);
  });
});
