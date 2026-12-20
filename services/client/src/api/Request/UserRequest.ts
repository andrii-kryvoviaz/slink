import { z } from 'zod';

import { changes } from '@slink/api/Response/User/UserPreferencesResponse';

type UserSort = 'createdAt' | 'updatedAt' | 'displayName' | 'email' | 'status';

export type UserListFilter = {
  limit?: number;
  orderBy?: UserSort;
  order?: 'asc' | 'desc';
  searchTerm?: string | null;
};

const patch = changes.extend({
  'license.syncToImages': z.boolean().optional(),
});

const toggle = z
  .stringbool({
    truthy: ['true'],
    falsy: ['false'],
    case: 'sensitive',
  })
  .optional();

export const form = patch.extend({
  'image.externalUploadAutoPublish': toggle,
  'license.syncToImages': toggle,
});

export type UserPreferencesPatch = z.output<typeof patch>;
