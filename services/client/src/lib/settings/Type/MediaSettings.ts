import { z } from 'zod';

export const media = z.object({
  maxSize: z.string(),
  chunkSize: z.string(),
  allowOnlyPublicMedia: z.boolean(),
  enableDeduplication: z.boolean(),
  enableLicensing: z.boolean(),
  allowedFormats: z.string().optional(),
  allowedMimeTypes: z.array(z.string()).optional(),
  allowedFormatLabels: z.array(z.string()).optional(),
});

export type MediaSettings = z.infer<typeof media>;
