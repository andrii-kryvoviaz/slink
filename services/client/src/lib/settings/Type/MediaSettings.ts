import { z } from 'zod';

import { known } from '@slink/lib/settings/Type/MediaFormat';

export const media = z.object({
  maxSize: z.string(),
  chunkSize: z.string(),
  allowOnlyPublicMedia: z.boolean(),
  enableDeduplication: z.boolean(),
  enableLicensing: z.boolean(),
  allowedFormats: z.string().default('all'),
  allowedVideoFormats: z.string().default('all'),
  allowedMimeTypes: z.array(z.string()).optional(),
  allowedFormatLabels: z.array(z.string()).optional(),
  formats: z.array(known).optional(),
});

export type MediaSettings = z.infer<typeof media>;
