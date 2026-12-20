import { z } from 'zod';

export const image = z.object({
  maxSize: z.string(),
  chunkSize: z.string(),
  stripExifMetadata: z.boolean(),
  compressionQuality: z.number(),
  allowOnlyPublicImages: z.boolean(),
  enableDeduplication: z.boolean(),
  enableLicensing: z.boolean(),
  forceFormatConversion: z.boolean(),
  targetFormat: z.string().nullable(),
  convertAnimatedImages: z.boolean(),
  allowedFormats: z.number().optional(),
  allowedMimeTypes: z.array(z.string()).optional(),
  allowedFormatLabels: z.array(z.string()).optional(),
});

export type ImageSettings = z.infer<typeof image>;
