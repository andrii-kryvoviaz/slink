import { policies } from '@slink/lib/server/access/policies';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

export const load: PageServerLoad = ({ params }) => {
  return { shareId: params.shareId };
};
