import { z } from 'zod';

import { page } from '@slink/api/Response/Common/ListingMetadata';
import { user } from '@slink/api/Response/User/SingleUserResponse';

export const users = page(user);
export type UserListingItem = z.infer<typeof user>;
export type UserListingResponse = z.infer<typeof users>;
