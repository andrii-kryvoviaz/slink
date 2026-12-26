import { z } from 'zod';

import { placement } from '@slink/api/Response/Feed/FeedResponse';
import {
  revision,
  unavailable,
} from '@slink/api/Response/Resource/ResourceResponse';

import { ImageFeedEventType } from '@slink/lib/enum/ImageFeedEventType';

export const change = z.discriminatedUnion('event', [
  z.object({
    event: z.literal(ImageFeedEventType.Added),
    item: placement.optional(),
    resource: revision,
  }),
  z.object({
    event: z.literal(ImageFeedEventType.Updated),
    resource: revision,
  }),
  z.object({
    event: z.literal(ImageFeedEventType.Removed),
    resource: unavailable,
  }),
]);
