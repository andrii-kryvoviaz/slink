import { z } from 'zod';

import { LandingPage } from '@slink/lib/enum/LandingPage';
import { licenses } from '@slink/lib/enum/License';
import { Locale, Theme } from '@slink/lib/settings/Settings.enums';

function schema(mode: 'read' | 'write') {
  function field<T extends z.ZodType>(type: T) {
    const value = type.nullish();
    if (mode === 'read') return value.catch(null);
    return value;
  }

  return z.object({
    'license.default': field(z.enum(licenses)),
    'navigation.landingPage': field(z.enum(LandingPage)),
    'image.defaultVisibility': field(z.enum(['public', 'private'])),
    'image.stripExifMetadataOverride': field(
      z.enum(['default', 'strip', 'keep']),
    ),
    'image.externalUploadAutoPublish': field(z.boolean()),
    'display.language': field(z.enum(Locale)),
    'display.theme': field(z.enum(Theme)),
  });
}

export const preferences = schema('read');
export const changes = schema('write');
export type UserPreferencesResponse = z.output<typeof preferences>;
