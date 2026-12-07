import { type Page } from '@playwright/test';

import { BasePage } from './BasePage';

export class TagsPage extends BasePage {
  static readonly URL = '/tags';

  readonly createButton = this.page
    .getByRole('button', { name: 'Create', exact: true })
    .first();
  readonly nameInput = this.page.getByPlaceholder(
    'e.g., Nature, Photography, Art',
  );

  constructor(page: Page) {
    super(page);
  }

  nameError() {
    return this.fieldError(this.nameInput);
  }

  async goto() {
    await this.page.goto(TagsPage.URL);
  }

  async openCreateDialog() {
    await this.clickUntil(this.createButton, this.nameInput);
  }

  async submitName(name: string) {
    const sent = this.page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        new URL(response.url()).pathname.endsWith('/api/tags'),
    );

    await this.nameInput.fill(name);
    await this.nameInput.press('Enter');
    await sent;
  }
}
