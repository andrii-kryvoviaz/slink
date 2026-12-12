import { z } from 'zod';

export const access = z.object({
  allowGuestUploads: z.boolean(),
  allowUnauthenticatedAccess: z.boolean(),
  requireAuthForMediaShares: z.boolean(),
  requireAuthForCollectionShares: z.boolean(),
  requireSsl: z.boolean(),
});

export type AccessSettings = z.infer<typeof access>;
