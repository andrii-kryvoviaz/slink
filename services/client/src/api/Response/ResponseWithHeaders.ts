import { z } from 'zod';

export const headers = z.object({ headers: z.instanceof(Headers) });
export type ResponseWithHeaders = z.infer<typeof headers>;
