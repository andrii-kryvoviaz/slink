import { z } from 'zod';

import { date, id } from '@slink/api/Response/Common/Fields';

export const share = z.object({
  shareId: id,
  shareUrl: z.string(),
  type: z.enum(['image', 'collection']),
  created: z.boolean(),
  expiresAt: date.nullable(),
  requiresPassword: z.boolean(),
});

export type ShareResponse = z.infer<typeof share>;
