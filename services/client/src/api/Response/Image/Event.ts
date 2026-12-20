import { z } from 'zod';

import { actor, id } from '@slink/api/Response/Common/Fields';

import { ImageFeedEventType } from '@slink/lib/enum/ImageFeedEventType';

import { attributes, published } from './ImageListingResponse';

const item = published
  .pick({
    id: true,
    position: true,
    url: true,
    metadata: true,
    bookmarkCount: true,
  })
  .extend({
    owner: actor.extend({ id: z.string() }),
    attributes: attributes.extend({ isPublic: z.literal(true) }),
  });

export const change = z.discriminatedUnion('event', [
  z.object({
    event: z.literal([ImageFeedEventType.Added, ImageFeedEventType.Updated]),
    image: item,
  }),
  z.object({ event: z.literal(ImageFeedEventType.Removed), imageId: id }),
]);
