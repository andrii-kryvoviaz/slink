import { z } from 'zod';

import { actor, date, id } from '@slink/api/Response/Common/Fields';
import { feed } from '@slink/api/Response/Common/ListingMetadata';
import {
  resource,
  unavailable,
} from '@slink/api/Response/Resource/ResourceResponse';

const bookmark = z.object({
  id,
  resource: z.union([resource, unavailable]),
  createdAt: date,
});
const bookmarker = actor.extend({ bookmarkedAt: date });
export const bookmarks = feed(bookmark);
export const bookmarkers = feed(bookmarker);
export const bookmarked = z.object({
  isBookmarked: z.boolean(),
  bookmarkCount: z.number(),
});
export const removed = bookmarked.optional();

export type BookmarkItem = z.infer<typeof bookmark>;
export type BookmarkListingResponse = z.infer<typeof bookmarks>;
export type BookmarkStatusResponse = z.infer<typeof bookmarked>;
export type BookmarkerItem = z.infer<typeof bookmarker>;
export type BookmarkersResponse = z.infer<typeof bookmarkers>;
