import type { ErrorList } from '@slink/api/Exceptions';
import type { UserPreferencesResponse } from '@slink/api/Response';
import { changes } from '@slink/api/Response/User/UserPreferencesResponse';

import { LandingPage } from '@slink/lib/enum/LandingPage';
import type { LicenseId } from '@slink/lib/enum/License';
import { Locale, Theme } from '@slink/lib/settings/Settings.enums';
import { context, use } from '@slink/lib/state';
import { Preferences } from '@slink/lib/state/Preferences.svelte';
import { action } from '@slink/lib/utils/form/action.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

type Feedback = { errors?: ErrorList; preferences?: unknown };

export const Input = context<{
  readonly form: Feedback | null | undefined;
  readonly preferences: UserPreferencesResponse | null;
}>();

export class Editor {
  readonly submit;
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

  constructor() {
    const owner = use(Preferences);
    const input = use(Input);
    const preferences = input.preferences;
    let submitted = false;
    this.submit = action<Feedback, Feedback>({
      initial: () => input.form,
      reset: false,
      fallback: () => messages.general.somethingWentWrong,
      start: () => {
        submitted = this.syncToImages;
      },
      success: async (result) => {
        if (!owner.active) return;
        const parsed = changes.safeParse(result.preferences);
        if (parsed.success) await owner.commit(parsed.data);
        if (!owner.active) return;
        if (this.syncToImages === submitted) this.syncToImages = false;
        toast.success(messages.preferences.updated);
      },
    });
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
  }
}
