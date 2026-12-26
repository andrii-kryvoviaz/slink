import { z } from 'zod';

import { actor, date, id } from '@slink/api/Response/Common/Fields';

import { ImageFeedEventType } from '@slink/lib/enum/ImageFeedEventType';

const media = z.object({
  url: z.string().min(1),
  fileName: z.string(),
  alt: z.string(),
  mimeType: z.string(),
  width: z.number().nullable(),
  height: z.number().nullable(),
  size: z.number().nullable(),
});

const image = z.object({
  id,
  type: z.literal('image'),
  owner: actor,
  isPublic: z.literal(true),
  views: z.number(),
  createdAt: date,
  bookmarkCount: z.number(),
  description: z.string(),
  media,
});

export const change = z.discriminatedUnion('event', [
  z.object({
    event: z.literal([ImageFeedEventType.Added, ImageFeedEventType.Updated]),
    resource: image,
  }),
  z.object({
    event: z.literal(ImageFeedEventType.Removed),
    resource: z.object({ id, type: z.string() }),
  }),
]);

export type ImageResource = z.infer<typeof image>;
