import type { UserPreferencesResponse } from '@slink/api/Response';

import { LandingPage } from '@slink/lib/enum/LandingPage';
import type { LicenseId } from '@slink/lib/enum/License';
import { Locale, Theme } from '@slink/lib/settings/Settings.enums';

export class PreferencesPageState {
  locale: Locale;
  theme: Theme;
  landingPage: LandingPage;
  visibility: NonNullable<UserPreferencesResponse['image.defaultVisibility']>;
  exifPreference: NonNullable<
    UserPreferencesResponse['image.stripExifMetadataOverride']
  >;
  externalUploadAutoPublish: boolean;
  license: LicenseId;
  syncToImages = $state(false);

  private _locale: Locale;

  constructor(preferences: UserPreferencesResponse | null) {
    this.locale = $state(preferences?.['display.language'] ?? Locale.EN);
    this.theme = $state(preferences?.['display.theme'] ?? Theme.DEFAULT);
    this.landingPage = $state(
      preferences?.['navigation.landingPage'] ?? LandingPage.Explore,
    );
    this.visibility = $state(
      preferences?.['image.defaultVisibility'] ?? 'private',
    );
    this.exifPreference = $state(
      preferences?.['image.stripExifMetadataOverride'] ?? 'default',
    );
    this.externalUploadAutoPublish = $state(
      preferences?.['image.externalUploadAutoPublish'] ?? false,
    );
    this.license = $state(
      preferences?.['license.default'] ?? 'all-rights-reserved',
    );
    this._locale = this.locale;
  }

  async commit(apply: (locale: Locale) => void | Promise<void>) {
    this.syncToImages = false;
    if (this.locale === this._locale) return;
    await apply(this.locale);
    this._locale = this.locale;
  }
}
