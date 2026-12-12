import { z } from 'zod';

import { actor, date, id } from '@slink/api/Response/Common/Fields';
import { page } from '@slink/api/Response/Common/ListingMetadata';

import { CommentEventType } from '@slink/lib/enum/CommentEventType';

const reference = z.object({
  id,
  author: actor.nullable(),
  isDeleted: z.boolean(),
  displayContent: z.string(),
});

export const item = reference.extend({
  content: z.string(),
  referencedComment: reference.nullable(),
  createdAt: date,
  updatedAt: date.nullable(),
  isEdited: z.boolean(),
  editable: date,
});

export const listing = page(item);

export const change = z.discriminatedUnion('event', [
  z.object({
    event: z.literal([CommentEventType.Created, CommentEventType.Edited]),
    comment: item,
  }),
  z.object({ event: z.literal(CommentEventType.Deleted), commentId: id }),
]);

export type CommentAuthor = z.infer<typeof actor>;
export type ReferencedComment = z.infer<typeof reference>;
export type CommentItem = z.infer<typeof item>;
export type CommentListingResponse = z.infer<typeof listing>;
