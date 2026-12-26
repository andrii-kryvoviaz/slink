import { policies } from '@slink/lib/server/access/policies';
import { MediaProxy } from '@slink/lib/server/media/MediaProxy';

import type { RequestHandler } from './$types';

export const _access = policies.open;

export const GET: RequestHandler = (event) => MediaProxy.forward(event);

export const HEAD: RequestHandler = (event) => MediaProxy.forward(event);
