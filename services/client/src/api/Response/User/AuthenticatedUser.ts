import { z } from 'zod';

import { actor } from '@slink/api/Response/Common/Fields';

export const current = actor.extend({
  username: z.string().nullable().default(null),
  email: z.string().nullable().default(null),
});

export type AuthenticatedUser = z.infer<typeof current>;
