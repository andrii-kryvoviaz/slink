import { z } from 'zod';

import { actor, date } from '@slink/api/Response/Common/Fields';

import { UserStatus } from '@slink/lib/auth/Type/User';
import { roles } from '@slink/lib/auth/Type/UserRole';

export const user = actor.extend({
  email: z.string().nullable(),
  username: z.string().nullable(),
  createdAt: date,
  updatedAt: date.nullable(),
  status: z.enum(UserStatus),
  roles: z.array(z.enum(roles)),
});

export type SingleUserResponse = z.infer<typeof user>;
