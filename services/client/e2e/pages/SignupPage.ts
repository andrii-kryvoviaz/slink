import { visit } from '@e2e/helpers/ssr';
import type { Page } from '@playwright/test';

import { BasePage } from './BasePage';

type Registration = {
  username: string;
  email: string;
  password: string;
  confirm: string;
};

export class SignupPage extends BasePage {
  static readonly URL = '/profile/signup';

  readonly usernameInput = this.page.getByPlaceholder('Choose a username');
  readonly emailInput = this.page.getByPlaceholder('Enter your email');
  readonly passwordInput = this.page.getByPlaceholder(
    'Create a strong password',
  );
  readonly confirmPasswordInput = this.page.getByPlaceholder(
    'Confirm your password',
  );
  readonly submitButton = this.page.getByRole('button', {
    name: 'Create Account',
  });

  constructor(page: Page) {
    super(page);
  }

  get heading() {
    return this.page.getByRole('heading', { name: 'Create Account' });
  }

  async goto() {
    await visit(this.page, SignupPage.URL);
  }

  async signup(data: Registration) {
    await this.goto();
    await this.heading.waitFor({ state: 'visible' });
    return await this.enter(data);
  }

  async enter(data: Registration) {
    await this.usernameInput.fill(data.username);
    await this.emailInput.fill(data.email);
    await this.fillField(this.passwordInput, data.password);
    await this.fillField(this.confirmPasswordInput, data.confirm);
    return await this.submit(this.submitButton);
  }
}
