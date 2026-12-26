import { z } from 'zod';

import { date, id, reference } from '@slink/api/Response/Common/Fields';
import { feed } from '@slink/api/Response/Common/ListingMetadata';
import { share } from '@slink/api/Response/Share/ShareResponse';

export const collection = reference.extend({
  userId: id,
  isPublic: z.boolean(),
  description: z.string().nullable(),
  itemCount: z.number().optional(),
  coverImage: z.string().nullish(),
  sharing: share.optional(),
  createdAt: date,
  updatedAt: date.nullable(),
});

export const collections = feed(collection);
export type CollectionResponse = z.infer<typeof collection>;
export type CollectionListingResponse = z.infer<typeof collections>;
export type CollectionReference = z.infer<typeof reference>;
