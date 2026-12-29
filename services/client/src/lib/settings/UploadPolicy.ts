import type { UserPreferencesResponse } from '@slink/api/Response/User/UserPreferencesResponse';

import type { PublicSettings } from '@slink/lib/settings/Type/GlobalSettings';

export interface UploadPolicy {
  stripExif: boolean;
  allowOnlyPublicMedia: boolean;
  allowedMimeTypes: string[];
  allowedFormatLabels: string[];
  maxSize: string | null;
  defaultVisibility: UserPreferencesResponse['media.defaultVisibility'];
}

const resolveStripExif = (
  globalSettings: PublicSettings | null,
  userPreferences: UserPreferencesResponse | null,
): boolean => {
  const override =
    userPreferences?.['image.stripExifMetadataOverride'] ?? 'default';

  if (override === 'default') {
    return globalSettings?.image?.stripExifMetadata ?? true;
  }

  return override === 'strip';
};

export const resolveUploadPolicy = (
  globalSettings: PublicSettings | null,
  userPreferences: UserPreferencesResponse | null,
): UploadPolicy => ({
  stripExif: resolveStripExif(globalSettings, userPreferences),
  allowOnlyPublicMedia: globalSettings?.media?.allowOnlyPublicMedia ?? false,
  allowedMimeTypes: globalSettings?.media?.allowedMimeTypes ?? [],
  allowedFormatLabels: globalSettings?.media?.allowedFormatLabels ?? [],
  maxSize: globalSettings?.media?.maxSize ?? null,
  defaultVisibility: userPreferences?.['media.defaultVisibility'] ?? null,
});
