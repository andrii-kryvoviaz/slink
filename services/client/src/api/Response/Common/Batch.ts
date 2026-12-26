import { z } from 'zod';

import { id } from '@slink/api/Response/Common/Fields';

export const failed = z.array(z.object({ id, reason: z.string() }));
export const processed = z.object({ processed: z.array(id), failed });
