import { type Locator, expect } from '@playwright/test';

import { live } from '../helpers/ssr';
import { BasePage } from './BasePage';

export type RegistrationPolicyLabel = 'Inherit' | 'Allowed' | 'Blocked';
export type ApprovalPolicyLabel = 'Inherit' | 'Required' | 'Auto-approve';

export class SsoSettingsPage extends BasePage {
  static readonly LIST_URL = '/admin/settings/sso';

  get registrationPolicyGroup(): Locator {
    return this.page.getByRole('radiogroup', {
      name: 'New user registration policy',
    });
  }

  get approvalPolicyGroup(): Locator {
    return this.page.getByRole('radiogroup', {
      name: 'Admin approval policy',
    });
  }

  registrationPolicyRadio(label: RegistrationPolicyLabel): Locator {
    return this.registrationPolicyGroup.getByRole('radio', {
      name: `Select ${label}`,
      exact: true,
    });
  }

  approvalPolicyRadio(label: ApprovalPolicyLabel): Locator {
    return this.approvalPolicyGroup.getByRole('radio', {
      name: `Select ${label}`,
      exact: true,
    });
  }

  get registrationPolicyInfo(): Locator {
    return this.page.getByRole('button', {
      name: 'New User Registration options',
    });
  }

  get approvalPolicyInfo(): Locator {
    return this.page.getByRole('button', { name: 'Admin Approval options' });
  }

  get callbackUrlButton(): Locator {
    return this.page.getByRole('button', { name: /\/profile\/sso\/callback$/ });
  }

  get callbackUrlCopyButton(): Locator {
    return this.callbackUrlButton.locator('xpath=following-sibling::button');
  }

  get callbackUrlChip(): Locator {
    return this.page
      .locator('div')
      .filter({ has: this.page.getByText('Callback URL', { exact: true }) })
      .filter({ has: this.callbackUrlButton })
      .last();
  }

  get callbackUrlGuidance(): Locator {
    return this.page.getByText(
      "Add this callback URL to your identity provider's allowed redirect URIs",
      { exact: true },
    );
  }

  get autoRedirectRow(): Locator {
    return this.page
      .locator('div')
      .filter({ has: this.page.getByText('Auto-redirect', { exact: true }) })
      .filter({ has: this.page.locator('[data-slot="select-trigger"]') })
      .last();
  }

  get autoRedirectTrigger(): Locator {
    return this.autoRedirectRow.locator('[data-slot="select-trigger"]');
  }

  async selectAutoRedirect(label: string) {
    const option = this.page.getByRole('option', { name: label, exact: true });

    await this.clickUntil(this.autoRedirectTrigger, option);

    const saved = this.page.waitForResponse(
      (response) =>
        response.url().includes('/api/settings') &&
        response.request().method() === 'POST',
    );
    await option.click();
    await expect(this.page.getByRole('option')).toHaveCount(0);

    return saved;
  }

  async openRegistrationPolicyInfo() {
    await this.openHoverCard(this.registrationPolicyInfo);
  }

  async openApprovalPolicyInfo() {
    await this.openHoverCard(this.approvalPolicyInfo);
  }

  async closeHoverCards() {
    await this.page.mouse.move(0, 0);
    await expect(
      this.page.locator('[data-slot="hover-card-content"]'),
    ).toBeHidden();
  }

  private async openHoverCard(trigger: Locator) {
    const content = this.page.locator('[data-slot="hover-card-content"]');
    await expect(async () => {
      await trigger.hover();
      await expect(content.first()).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 10000 });
  }

  get customProviderTile(): Locator {
    return this.page
      .getByRole('button', { name: 'Custom', exact: true })
      .or(
        this.providerTileGrid.getByRole('button').filter({ hasNotText: /\S/ }),
      );
  }

  get customProviderNameInput(): Locator {
    return this.page.getByPlaceholder('e.g. My SSO Provider');
  }

  get slugInput(): Locator {
    return this.page.getByPlaceholder('e.g. my-provider');
  }

  get discoveryUrlInput(): Locator {
    return this.page.getByPlaceholder('https://idp.example.com');
  }

  get clientIdInput(): Locator {
    return this.page.getByPlaceholder('OAuth Client ID');
  }

  get clientSecretInput(): Locator {
    return this.page.getByPlaceholder('OAuth Client Secret');
  }

  get addProviderButton(): Locator {
    return this.page.getByRole('button', { name: 'Add Provider' });
  }

  get updateProviderButton(): Locator {
    return this.page.getByRole('button', { name: 'Update Provider' });
  }

  providerRow(slug: string): Locator {
    return this.page
      .locator('div', { has: this.page.getByText(slug, { exact: true }) })
      .filter({ has: this.page.getByRole('switch') })
      .last();
  }

  async gotoList() {
    await this.page.goto(SsoSettingsPage.LIST_URL);
  }

  async gotoNew() {
    await this.page.goto(`${SsoSettingsPage.LIST_URL}/new`);
    await live(this.page);
  }

  async gotoEdit(id: string) {
    await this.page.goto(`${SsoSettingsPage.LIST_URL}/${id}/edit`);
    await live(this.page);
  }

  async waitForList() {
    await this.page.waitForURL(`**${SsoSettingsPage.LIST_URL}`);
  }

  async selectCustomProvider() {
    await this.clickUntil(
      this.customProviderTile,
      this.customProviderNameInput,
    );
  }

  async selectRegistrationPolicy(label: RegistrationPolicyLabel) {
    await this.checkRadio(this.registrationPolicyRadio(label));
  }

  async selectApprovalPolicy(label: ApprovalPolicyLabel) {
    await this.checkRadio(this.approvalPolicyRadio(label));
  }

  async fillCustomProviderForm(fields: {
    name: string;
    slug: string;
    discoveryUrl: string;
    clientId: string;
    clientSecret: string;
  }) {
    await this.customProviderNameInput.fill(fields.name);
    await this.slugInput.fill(fields.slug);
    await this.discoveryUrlInput.fill(fields.discoveryUrl);
    await this.clientIdInput.fill(fields.clientId);
    await this.clientSecretInput.fill(fields.clientSecret);
  }

  async submitProvider(button: Locator) {
    const sent = this.page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname.includes(
          '/api/admin/oauth/providers',
        ) && ['POST', 'PUT'].includes(response.request().method()),
    );

    await button.click();
    await sent;
  }

  private get providerTileGrid(): Locator {
    return this.page
      .locator('div', {
        has: this.page.getByRole('button', { name: 'Google' }),
      })
      .last();
  }

  private async checkRadio(radio: Locator) {
    await expect(async () => {
      await radio.click();
      await expect(radio).toHaveAttribute('aria-checked', 'true', {
        timeout: 1000,
      });
    }).toPass({ timeout: 15000 });
  }
}
