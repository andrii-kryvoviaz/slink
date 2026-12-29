import { z } from 'zod';

import { settings } from '@slink/lib/settings/Type/GlobalSettings';
import { format } from '@slink/lib/settings/Type/MediaFormat';

export const global = settings.extend({
  meta: z
    .object({
      mediaFormats: z.array(format).optional(),
      videoFormats: z.array(format).optional(),
    })
    .optional(),
});
export const partial = global.partial();

export type SettingsResponse = z.infer<typeof global>;
