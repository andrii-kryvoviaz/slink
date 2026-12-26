import { z } from 'zod';

import { id } from '@slink/api/Response/Common/Fields';
import { feed } from '@slink/api/Response/Common/ListingMetadata';
import {
  type ShareResponse,
  share,
} from '@slink/api/Response/Share/ShareResponse';

const shareable = z.object({
  id,
  name: z.string(),
  previewUrl: z.string().nullable(),
  width: z.number().optional(),
  height: z.number().optional(),
  format: z.string().optional(),
});
const variant = z.object({
  width: z.number().nullable(),
  height: z.number().nullable(),
  filter: z.string().nullable(),
  format: z.string().nullable(),
});
const item = share.omit({ created: true }).extend({
  shortCode: z.string().nullable(),
  isPublished: z.boolean(),
  isExpired: z.boolean(),
  createdAt: z.string(),
  shareable,
  variant,
});

export const shares = feed(item);

export type ShareListItemShareable = z.infer<typeof shareable>;
export type ShareListItemVariant = z.infer<typeof variant>;
export type ShareListItemResponse = z.infer<typeof item>;
export type ShareListingResponse = z.infer<typeof shares>;

export type ShareExpiryFilter = 'any' | 'hasExpiry' | 'expired' | 'noExpiry';

export type ShareProtectionFilter = 'any' | 'passwordProtected' | 'noPassword';

export interface ShareListQuery {
  limit?: number;
  cursor?: string;
  orderBy?: string;
  order?: 'asc' | 'desc';
  searchTerm?: string;
  expiry?: ShareExpiryFilter;
  protection?: ShareProtectionFilter;
  type?: 'all' | 'image' | 'collection';
  shareableId?: string;
  shareableType?: ShareResponse['type'];
}
