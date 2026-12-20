import { z } from 'zod';

import { UserStatus } from '@slink/lib/auth/Type/User';

export const counts = z.partialRecord(z.enum(UserStatus), z.number());

export type UserAnalyticsData = z.infer<typeof counts>;
export type UserAnalyticsResponse = UserAnalyticsData;
