import { z } from 'zod';

export const user = z.object({
  allowRegistration: z.boolean(),
  localAuthEnabled: z.boolean(),
  approvalRequired: z.boolean(),
  password: z.object({
    minLength: z.number().optional(),
    requirements: z.number(),
  }),
  autoRedirectProviderId: z.string().nullable(),
});

export type UserSettings = z.infer<typeof user>;
