import { z } from 'zod';

import { date, id } from '@slink/api/Response/Common/Fields';
import { feed } from '@slink/api/Response/Common/ListingMetadata';
import { resource } from '@slink/api/Response/Resource/ResourceResponse';

export const placement = z.object({
  id,
  position: z.number(),
  addedAt: date,
});

const group = z.object({ id, name: z.string(), itemCount: z.number() });
const absent = z.never().optional();

export const feedItem = z.union([
  placement.extend({ resource, group: absent }),
  placement.extend({ group, resource: absent }),
]);
export const items = feed(feedItem);

export type Placement = z.infer<typeof placement>;
export type FeedItem = z.infer<typeof feedItem>;
export type FeedItemsResponse = z.infer<typeof items>;

export function key(item: FeedItem) {
  if (item.resource) return item.resource.id;
  return item.group.id;
}
