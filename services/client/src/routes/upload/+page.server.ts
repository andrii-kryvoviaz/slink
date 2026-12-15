import { policies } from '@slink/lib/server/access/policies';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

export const load: PageServerLoad = async ({ locals }) => {
  const { user, uploadPolicy } = locals;

  return {
    user,
    uploadPolicy,
  };
};
