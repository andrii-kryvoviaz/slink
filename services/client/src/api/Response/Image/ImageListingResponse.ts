import { z } from 'zod';

import { actor, date, id, reference } from '@slink/api/Response/Common/Fields';
import { feed } from '@slink/api/Response/Common/ListingMetadata';
import { tag } from '@slink/api/Response/Tag/TagResponse';

import { license } from '@slink/lib/enum/License';

export const views = z
  .number()
  .nullable()
  .transform((value) => value ?? 0);
export const dimensions = z.object({
  size: z.number(),
  mimeType: z.string(),
  width: z.number(),
  height: z.number(),
});
export const attributes = z.object({
  fileName: z.string(),
  description: z.string(),
  alt: z.string(),
  isPublic: z.boolean(),
  createdAt: date,
  views,
});
export const embedded = z.object({
  id,
  url: z.string().min(1).optional(),
  owner: actor.extend({ email: z.string().optional() }),
  attributes,
  metadata: dimensions,
  license: license.optional(),
  bookmarkCount: z.number(),
  isBookmarked: z.boolean().optional(),
  collections: z.array(reference).optional(),
  tags: z.array(tag).optional(),
});
export const image = embedded.extend({ url: z.string().min(1) });
export const published = image.extend({ position: z.string().min(1) });
export const gallery = feed(published);
export const history = feed(
  image.extend({ bookmarkCount: z.number().default(0) }),
);
export const plain = z.object({ data: z.array(embedded) });

export type LicenseInfo = z.infer<typeof license>;
export type ImageListingItem = z.infer<typeof image>;
export type PublicImage = z.infer<typeof published>;
export type ImageListingResponse = z.infer<typeof gallery>;
export type ImagePlainListingResponse = z.infer<typeof plain>;
