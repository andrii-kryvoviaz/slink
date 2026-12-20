import { z } from 'zod';

import { reference } from '@slink/api/Response/Common/Fields';
import {
  attributes,
  dimensions,
  embedded,
} from '@slink/api/Response/Image/ImageListingResponse';

export const details = z.object({
  ...embedded.pick({ id: true, bookmarkCount: true }).shape,
  ...attributes.shape,
  ...dimensions.shape,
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
