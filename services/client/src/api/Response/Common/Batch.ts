import { z } from 'zod';

import { id } from '@slink/api/Response/Common/Fields';

const reason = z.enum(['not_found', 'forbidden', 'failed']);

export const batch = z.object({
  processed: z.array(id),
  failed: z.array(z.object({ id, reason })),
});

export type BatchResult = z.infer<typeof batch>;
