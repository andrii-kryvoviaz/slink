import { z } from 'zod';

import { id, reference } from '@slink/api/Response/Common/Fields';

export const details = z.object({
  id,
  bookmarkCount: z.number(),
  fileName: z.string(),
  caption: z.string(),
  alt: z.string(),
  isPublic: z.boolean(),
  views: z
    .number()
    .nullable()
    .transform((value) => value ?? 0),
  size: z.number(),
  mimeType: z.string(),
  width: z.number(),
  height: z.number(),
  createdAt: z.string(),
  updatedAt: z.string().nullable(),
  src: z.string(),
  supportsResize: z.boolean(),
  supportsFormatConversion: z.boolean(),
  isAnimated: z.boolean(),
  license: z.string().nullable(),
  collections: z.array(reference).optional(),
});

export type ImageDetailsResponse = z.infer<typeof details>;
