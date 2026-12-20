import { z } from 'zod';

import { id } from '@slink/api/Response/Common/Fields';

export const share = z.object({
  shareId: id,
  shareUrl: z.string(),
  type: z.enum(['image', 'collection']),
  created: z.boolean(),
  expiresAt: z.string().nullable(),
  requiresPassword: z.boolean(),
});

export type ShareResponse = z.infer<typeof share>;
export type ShareableType = ShareResponse['type'];
