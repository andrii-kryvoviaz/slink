import { z } from 'zod';

import { id } from '@slink/api/Response/Common/Fields';

export const signup = z.object({ id });
export type SignupResponse = z.infer<typeof signup>;
