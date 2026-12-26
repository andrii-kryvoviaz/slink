import { z } from 'zod';

import { placement } from '@slink/api/Response/Feed/FeedResponse';
import {
  revision,
  unavailable,
} from '@slink/api/Response/Resource/ResourceResponse';

import { ResourceFeedEventType } from '@slink/lib/enum/ResourceFeedEventType';

export const change = z.discriminatedUnion('event', [
  z.object({
    event: z.literal(ResourceFeedEventType.Added),
    item: placement.optional(),
    resource: revision,
  }),
  z.object({
    event: z.literal(ResourceFeedEventType.Updated),
    resource: revision,
  }),
  z.object({
    event: z.literal(ResourceFeedEventType.Removed),
    resource: unavailable,
  }),
]);
