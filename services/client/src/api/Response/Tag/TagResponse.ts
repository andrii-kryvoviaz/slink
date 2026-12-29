import { z } from 'zod';

import { date, reference } from '@slink/api/Response/Common/Fields';
import { page } from '@slink/api/Response/Common/ListingMetadata';

const timestamp = z.union([date, z.string()]).nullish();
export const tag = reference.extend({
  path: z.string(),
  isRoot: z.boolean(),
  depth: z.number(),
  resourceCount: z.number(),
  childCount: z.number(),
  createdAt: timestamp,
  updatedAt: timestamp,
  get children(): z.ZodOptional<z.ZodArray<typeof tag>> {
    return z.optional(z.array(tag));
  },
});

export type Tag = z.infer<typeof tag>;
export const tags = page(tag);
export type TagListingResponse = z.infer<typeof tags>;
