import { z } from 'zod';

export const login = z.object({
  access_token: z.string().min(1),
  refresh_token: z.string().min(1),
});

export type LoginResponse = z.infer<typeof login>;
