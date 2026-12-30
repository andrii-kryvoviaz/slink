import { z } from 'zod';

import {
  actor,
  date,
  id,
  poster,
  reference,
} from '@slink/api/Response/Common/Fields';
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

const measure = z
  .number()
  .nullable()
  .transform((value) => value ?? 0);

const file = z.object({
  url: z.string().min(1),
  fileName: z.string(),
  alt: z.string(),
  mimeType: z.string(),
  width: measure,
  height: measure,
  size: measure,
  license: license.optional(),
});

const collection = z.object({
  name: z.string(),
  itemCount: z.number(),
  coverUrl: z.string().nullish(),
});

export const image = shared.extend({
  type: z.literal('image'),
  media: file,
});
export const video = shared.extend({
  type: z.literal('video'),
  media: file.extend({
    duration: z.number(),
    poster: poster.default('ready'),
  }),
});
export const media = z.discriminatedUnion('type', [image, video]);
export const album = shared.extend({
  type: z.literal('collection'),
  bookmarkCount: z.number().default(0),
  collection,
});

export const resource = z.discriminatedUnion('type', [...media.options, album]);
export const revision = z.discriminatedUnion('type', [
  ...media.options,
  album.extend({ collection: collection.partial({ itemCount: true }) }),
]);
export const unavailable = z.strictObject({ id, type: z.string() });

export const mediaTypes = media.options.flatMap((option) => [
  ...option.shape.type.values,
]);
export const resourceTypes = resource.options.flatMap((option) => [
  ...option.shape.type.values,
]);

export type ResourceType = (typeof resourceTypes)[number];

export type ResourceItem = z.infer<typeof resource>;
export type MediaItem = z.infer<typeof media>;
export type ImageItem = z.infer<typeof image>;
export type VideoItem = z.infer<typeof video>;
export type CollectionItem = z.infer<typeof album>;
export type CollectionReference = z.infer<typeof reference>;
export type UnavailableItem = z.infer<typeof unavailable>;

export const isResource = (
  item: ResourceItem | UnavailableItem,
): item is ResourceItem => 'owner' in item;

export const hasMedia = (item: ResourceItem | UnavailableItem) =>
  isResource(item) && 'media' in item;

export const mediaListing = feed(media);
