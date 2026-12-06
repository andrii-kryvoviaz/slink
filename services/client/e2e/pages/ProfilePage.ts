import { type Locator, type Page } from '@playwright/test';

import { BasePage } from './BasePage';

export class ProfilePage extends BasePage {
  static readonly URL = '/profile';

  readonly oldPasswordInput = this.page.getByPlaceholder('Current password');
  readonly newPasswordInput = this.page.getByPlaceholder('New password');
  readonly confirmPasswordInput =
    this.page.getByPlaceholder('Confirm password');
  readonly displayNameInput = this.page.locator('input[name="display_name"]');
  readonly saveProfileButton = this.page.getByRole('button', {
    name: 'Save Changes',
  });
  readonly updatePasswordButton = this.page.getByRole('button', {
    name: 'Update Password',
  });

  constructor(page: Page) {
    super(page);
  }

  async goto() {
    await this.page.goto(ProfilePage.URL);
    await this.oldPasswordInput.waitFor({ state: 'visible' });
  }

  oldPasswordError(): Locator {
    return this.fieldError(this.oldPasswordInput);
  }

  displayNameError(): Locator {
    return this.fieldError(this.displayNameInput);
  }

  async saveDisplayName(value: string) {
    await this.displayNameInput.fill(value);
    await this.saveProfileButton.click();
  }

  async changePassword(oldPassword: string, newPassword: string) {
    await this.fillField(this.oldPasswordInput, oldPassword);
    await this.fillField(this.newPasswordInput, newPassword);
    await this.fillField(this.confirmPasswordInput, newPassword);
    await this.updatePasswordButton.click();
  }
}
