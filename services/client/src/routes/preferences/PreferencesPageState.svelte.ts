import type { UserPreferencesResponse } from '@slink/api/Response';

import { LandingPage } from '@slink/lib/enum/LandingPage';
import type { LicenseId } from '@slink/lib/enum/License';
import {
  Locale,
  Theme,
  resolveTheme,
} from '@slink/lib/settings/Settings.enums';

type ChangeHandler = (value: unknown) => void | Promise<void>;
type Snapshot = Pick<
  PreferencesPageState,
  | 'locale'
  | 'theme'
  | 'landingPage'
  | 'visibility'
  | 'exifPreference'
  | 'externalUploadAutoPublish'
  | 'license'
>;
type Field = keyof Snapshot;

export class PreferencesPageState {
  locale = $state(Locale.EN);
  theme = $state(Theme.DEFAULT);
  landingPage = $state(LandingPage.Explore);
  visibility = $state('private');
  exifPreference = $state('default');
  externalUploadAutoPublish = $state(false);
  license = $state<LicenseId>('all-rights-reserved');
  syncToImages = $state(false);

  private _snapshot: Partial<Snapshot> = {};
  private _changeHandlers: Array<{ field: Field; handler: ChangeHandler }> = [];

  constructor(preferences: UserPreferencesResponse | null) {
    this.locale = (preferences?.['display.language'] as Locale) ?? Locale.EN;
    this.theme = resolveTheme(preferences?.['display.theme']);
    this.landingPage =
      preferences?.['navigation.landingPage'] ?? LandingPage.Explore;
    this.visibility = preferences?.['image.defaultVisibility'] ?? 'private';
    this.exifPreference =
      preferences?.['image.stripExifMetadataOverride'] ?? 'default';
    this.externalUploadAutoPublish =
      preferences?.['image.externalUploadAutoPublish'] ?? false;
    this.license =
      (preferences?.['license.default'] as LicenseId) ?? 'all-rights-reserved';
    this._takeSnapshot();
  }

  onChanged(field: Field, handler: ChangeHandler) {
    this._changeHandlers.push({ field, handler });
  }

  async commit() {
    this.syncToImages = false;

    for (const { field, handler } of this._changeHandlers) {
      const current = this[field];
      if (current !== this._snapshot[field]) {
        await handler(current);
      }
    }

    this._takeSnapshot();
  }

  private _takeSnapshot() {
    this._snapshot = {
      locale: this.locale,
      theme: this.theme,
      landingPage: this.landingPage,
      visibility: this.visibility,
      exifPreference: this.exifPreference,
      externalUploadAutoPublish: this.externalUploadAutoPublish,
      license: this.license,
    } satisfies Snapshot;
  }
}
