import { z } from 'zod';

import { actor, date, id, poster } from '@slink/api/Response/Common/Fields';
import { page } from '@slink/api/Response/Common/ListingMetadata';

const type = z.enum(['comment', 'comment_reply', 'added_to_bookmarks']);
const reference = z.object({
  id,
  previewUrl: z.string().nullable(),
  poster: poster.default('ready'),
});
const comment = z.object({ id, text: z.string() });
const related = comment.extend({
  isDeleted: z.boolean(),
  referencedComment: comment.nullable(),
});

const notification = z.object({
  id,
  type,
  message: z.string(),
  reference,
  relatedComment: related.nullable(),
  actor: actor.nullable(),
  isRead: z.boolean(),
  createdAt: date,
});

export const notifications = page(notification);
export const unread = z.object({ count: z.number() });

export type NotificationType = z.infer<typeof type>;
export type NotificationActor = z.infer<typeof actor>;
export type NotificationReference = z.infer<typeof reference>;
export type NotificationReferencedComment = z.infer<typeof comment>;
export type NotificationRelatedComment = z.infer<typeof related>;
export type NotificationItem = z.infer<typeof notification>;
export type NotificationListingResponse = z.infer<typeof notifications>;
export type UnreadCountResponse = z.infer<typeof unread>;

export interface NotificationListQuery {
  type?: NotificationType;
  unread?: boolean;
}
