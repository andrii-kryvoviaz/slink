import { type Locator, type Page, expect } from '@playwright/test';

import { BasePage } from './BasePage';

const LOCALE_LABELS: Record<string, string> = {
  en: 'English',
  de: 'Deutsch',
  es: 'Español',
  fr: 'Français',
  it: 'Italiano',
  pl: 'Polski',
  uk: 'Українська',
  ja: '日本語',
  zh: '中文',
  ar: 'العربية',
};

const THEME_LABELS: Record<string, string> = {
  default: 'Default',
  nord: 'Nord',
};

export type PreferencesState = {
  landingPage: string;
  visibility: string;
  exif: string;
  license: string;
  theme: string;
  autoPublish: boolean;
  syncLicense: boolean;
};

export class PreferencesPage extends BasePage {
  static readonly URL = '/preferences';

  readonly localeTrigger = this.page
    .locator('[data-slot="select-trigger"]')
    .first();
  readonly appearanceSection = this.page
    .locator('section')
    .filter({ has: this.page.getByRole('heading', { name: 'Appearance' }) });
  readonly themeTrigger = this.appearanceSection.locator(
    '[data-slot="select-trigger"]',
  );
  readonly autoPublishSwitch = this.page.locator(
    'xpath=//input[contains(@name, ".externalUploadAutoPublish")]/preceding-sibling::*[@role="switch"][1]',
  );
  readonly saveButton = this.page.locator('button[type="submit"]:visible');

  readonly navigationSection = this.page
    .locator('section')
    .filter({ has: this.page.getByRole('heading', { name: 'Navigation' }) });
  readonly imageUploadsSection = this.page.locator('section').filter({
    has: this.page.getByRole('heading', { name: 'Media Uploads' }),
  });
  readonly licensingSection = this.page.locator('section').filter({
    has: this.page.getByRole('heading', { name: 'Media Licensing' }),
  });

  readonly landingPageTrigger = this.triggerForSetting('Default Landing Page');
  readonly visibilityTrigger = this.triggerForSetting('Default Visibility');
  readonly exifTrigger = this.triggerForSetting('EXIF Metadata');
  readonly licenseTrigger = this.triggerForSetting('Default License');

  readonly syncLicenseSwitch = this.licensingSection.getByRole('switch');

  constructor(page: Page) {
    super(page);
  }

  private triggerForSetting(label: string): Locator {
    return this.page.locator(
      `xpath=//h3[normalize-space()="${label}"]/ancestor::div[.//*[@data-slot="select-trigger"]][1]//*[@data-slot="select-trigger"]`,
    );
  }

  get heading() {
    return this.page.getByRole('heading', { name: 'Preferences' });
  }

  async goto() {
    await this.page.goto(PreferencesPage.URL);
  }

  async selectLocale(value: string) {
    await this.selectOption(this.localeTrigger, LOCALE_LABELS[value] ?? value);
  }

  async selectTheme(value: string) {
    await this.selectOption(this.themeTrigger, THEME_LABELS[value] ?? value);
  }

  async save() {
    const saved = this.page.waitForResponse(
      (response) =>
        response.url().includes('?/updatePreferences') &&
        response.request().method() === 'POST',
    );

    await this.saveButton.click();
    expect((await (await saved).json()).type).toBe('success');
  }

  async saveAndReload() {
    await this.save();
    await this.page.reload();
    await expect(this.heading).toBeVisible();
  }

  async expectState(state: PreferencesState) {
    await expect(this.landingPageTrigger).toHaveText(state.landingPage);
    await expect(this.visibilityTrigger).toHaveText(state.visibility);
    await expect(this.exifTrigger).toHaveText(state.exif);
    await expect(this.licenseTrigger).toHaveText(state.license);
    await expect(this.themeTrigger).toHaveText(state.theme);
    await expect(this.autoPublishSwitch).toHaveAttribute(
      'aria-checked',
      String(state.autoPublish),
    );
    await expect(this.syncLicenseSwitch).toHaveAttribute(
      'aria-checked',
      String(state.syncLicense),
    );
  }

  async selectOption(trigger: Locator, label: string) {
    const option = this.page.getByRole('option', { name: label, exact: true });

    await this.clickUntil(trigger, option);
    await option.click();
    await expect(this.page.getByRole('option')).toHaveCount(0);
  }

  async pickAnyLicense(): Promise<string> {
    const current = ((await this.licenseTrigger.textContent()) ?? '').trim();
    const anyOption = this.page
      .getByRole('option')
      .filter({ hasNotText: current })
      .first();

    await this.clickUntil(this.licenseTrigger, anyOption);
    const label = ((await anyOption.textContent()) ?? '').trim();

    await anyOption.click();
    await expect(this.page.getByRole('option')).toHaveCount(0);

    return label;
  }

  async setSwitch(switchLocator: Locator, checked: boolean) {
    await expect(async () => {
      await switchLocator.click();
      await expect(switchLocator).toHaveAttribute(
        'aria-checked',
        String(checked),
        {
          timeout: 1000,
        },
      );
    }).toPass({ timeout: 15000 });
  }
}
