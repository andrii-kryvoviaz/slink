import { z } from 'zod';

import { actor, date, id, reference } from '@slink/api/Response/Common/Fields';
import { feed } from '@slink/api/Response/Common/ListingMetadata';
import { tag } from '@slink/api/Response/Tag/TagResponse';

import { license } from '@slink/lib/enum/License';

const shared = z.object({
  id,
  owner: actor.extend({ email: z.string().optional() }),
  isPublic: z.boolean(),
  views: z.number(),
  createdAt: date,
  updatedAt: date.nullish(),
  bookmarkCount: z.number(),
  description: z.string().nullish(),
  isBookmarked: z.boolean().optional(),
  collections: z.array(reference).optional(),
  tags: z.array(tag).optional(),
});

const file = z.object({
  url: z.string().min(1),
  fileName: z.string(),
  alt: z.string(),
  mimeType: z.string(),
  width: z
    .number()
    .nullable()
    .transform((value) => value ?? 0),
  height: z
    .number()
    .nullable()
    .transform((value) => value ?? 0),
  size: z
    .number()
    .nullable()
    .transform((value) => value ?? 0),
  license: license.optional(),
});

const collection = z.object({
  name: z.string(),
  itemCount: z.number(),
  coverUrl: z.string().nullish(),
});

const media = shared.extend({
  type: z.enum(['image', 'video']),
  media: file,
});
const album = shared.extend({
  type: z.literal('collection'),
  bookmarkCount: z.number().default(0),
  collection,
});

export const resource = z.discriminatedUnion('type', [media, album]);
export const revision = z.discriminatedUnion('type', [
  media,
  album.extend({ collection: collection.partial({ itemCount: true }) }),
]);
export const unavailable = z.object({ id, type: z.string() });

export type ResourceItem = z.infer<typeof resource>;
export type MediaItem = z.infer<typeof media>;
export type CollectionItem = Extract<ResourceItem, { type: 'collection' }>;
export type UnavailableItem = z.infer<typeof unavailable>;

export const isResource = (
  item: ResourceItem | UnavailableItem,
): item is ResourceItem => 'owner' in item;

export const hasMedia = (
  item: ResourceItem | UnavailableItem,
): item is MediaItem & { type: 'image' } =>
  isResource(item) && item.type === 'image';

export const mediaListing = feed(media);
