import { z } from 'zod';

export const image = z.object({
  stripExifMetadata: z.boolean(),
  compressionQuality: z.number(),
  forceFormatConversion: z.boolean(),
  targetFormat: z.string().nullable(),
  convertAnimatedImages: z.boolean(),
});

export type ImageSettings = z.infer<typeof image>;
