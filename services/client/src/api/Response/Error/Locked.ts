import { z } from 'zod';

const code = z.string().optional().catch(undefined);

export const locked = z
  .object({
    requiresPassword: z.boolean().optional().catch(undefined),
    shareId: code,
    shortCode: code,
  })
  .catch({});

export type Payload = z.infer<typeof locked>;
