import { z } from 'zod';

export const accountStatus = z.object({ status: z.string() });
export type CheckStatusResponse = z.infer<typeof accountStatus>;
