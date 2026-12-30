import { z } from 'zod';

export const id = z.string().min(1);
export const actor = z.object({ id, displayName: z.string() });
export const reference = z.object({ id, name: z.string() });
export const date = z.object({
  formattedDate: z.string(),
  timestamp: z.number(),
});
export const poster = z.enum(['none', 'pending', 'ready']);

export type Moment = z.infer<typeof date>;
