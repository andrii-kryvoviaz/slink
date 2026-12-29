import { live } from '@e2e/helpers/ssr';
import {
  type Locator,
  type Page,
  type Response,
  expect,
} from '@playwright/test';

import { BasePage } from './BasePage';

export class ImageSettingsPage extends BasePage {
  static readonly URL = '/admin/settings/image';

  readonly maxSizeInput = this.page.locator('input[name$="MaxSize"]');
  readonly onlyPublicSwitch = this.page.locator(
    'xpath=//input[contains(@name, "AllowOnlyPublic")]/preceding-sibling::*[@role="switch"][1]',
  );
  readonly onlyPublicNotice = this.page.getByText(
    'New uploads are added to Explore automatically, and their owners cannot remove them. Images that are already private stay private until their owner publishes them.',
    { exact: true },
  );

  constructor(page: Page) {
    super(page);
  }

  get form(): Locator {
    return this.page.locator('form').filter({ has: this.maxSizeInput });
  }

  get saveButton(): Locator {
    return this.form.getByRole('button', { name: 'Save Changes' });
  }

  get maxSizeItem(): Locator {
    return this.page
      .locator('div.relative.flex-col', { has: this.maxSizeInput })
      .last();
  }

  async goto() {
    await this.page.goto(ImageSettingsPage.URL);
    await expect(this.maxSizeInput).toBeVisible();
    await live(this.page);
  }

  async fillMaxSize(amount: string) {
    const resetTrigger = this.maxSizeItem.getByLabel('Reset to default value');

    await expect(async () => {
      await this.maxSizeInput.fill(amount);
      await expect(resetTrigger).toHaveCSS('pointer-events', 'auto', {
        timeout: 1000,
      });
    }).toPass({ timeout: 15000 });
  }

  formatPill(name: string): Locator {
    return this.page
      .getByLabel('Allowed upload formats')
      .getByRole('button', { name, exact: true });
  }

  videoPill(name: string): Locator {
    return this.page
      .getByLabel('Allowed video formats')
      .getByRole('button', { name, exact: true });
  }

  async allowOnlyPublic(enabled: boolean) {
    await this.onlyPublicSwitch.click();
    await expect(this.onlyPublicSwitch).toHaveAttribute(
      'aria-checked',
      String(enabled),
    );
  }

  async save() {
    let saved: Response | undefined;

    await expect(async () => {
      const response = this.page.waitForResponse(
        (candidate) =>
          candidate.url().includes('/api/settings') &&
          candidate.request().method() === 'POST',
        { timeout: 2000 },
      );
      await this.saveButton.click();
      saved = await response;
    }).toPass({ timeout: 15000 });

    expect(saved?.ok()).toBe(true);
  }
}
