import { policies } from '@slink/lib/server/access/policies';
import { unavailable } from '@slink/lib/state/core/access';
import type { Target } from '@slink/lib/state/upload/Uploader.svelte';

import type { LayoutServerLoad } from './$types';

export const _access = policies.open;

export const load: LayoutServerLoad = async ({ locals, url }) => {
  const { user, uploadPolicy } = locals;
  const id = url.searchParams.get('collection');
  let target: Target = { kind: 'none' };
  if (id) {
    try {
      target = {
        kind: 'available',
        id,
        collection: await locals.api.collection.getById(id),
      };
    } catch (error) {
      if (!unavailable(error)) throw error;
      target = { kind: 'unavailable', id };
    }
  }

  return {
    user,
    uploadPolicy,
    target,
  };
};
