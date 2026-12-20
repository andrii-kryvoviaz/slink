import { access } from '@slink/lib/server/access';
import { policies } from '@slink/lib/server/access/policies';

export const _access = policies.admin;
export const load = access.enter;
