import { z } from 'zod';

import { date, id, reference } from '@slink/api/Response/Common/Fields';
import { feed } from '@slink/api/Response/Common/ListingMetadata';
import {
  embedded,
  image,
} from '@slink/api/Response/Image/ImageListingResponse';
import { share } from '@slink/api/Response/Share/ShareResponse';

const entry = z.object({
  id,
  itemId: id,
  itemType: z.enum(['image', 'video']),
  position: z.number(),
  addedAt: date,
  url: z.string().nullish(),
});

const item = z.union([
  entry.extend({ item: embedded, url: image.shape.url }).transform((row) => ({
    ...row,
    item: { ...row.item, url: row.url },
  })),
  entry.extend({ item: image.nullish() }),
]);

export const collection = reference.extend({
  userId: id,
  description: z.string().nullable(),
  itemCount: z.number().optional(),
  coverImage: z.string().nullish(),
  sharing: share.optional(),
  createdAt: date,
  updatedAt: date.nullable(),
});

export const collections = feed(collection);
export const items = feed(item);
export type CollectionItem = z.infer<typeof item>;
export type ItemType = CollectionItem['itemType'];
export type CollectionResponse = z.infer<typeof collection>;
export type CollectionListingResponse = z.infer<typeof collections>;
export type CollectionItemsResponse = z.infer<typeof items>;
export type CollectionReference = z.infer<typeof reference>;
