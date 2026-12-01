import { CollectionArchiveProxy } from '@slink/lib/server/archive/CollectionArchiveProxy';

import type { RequestHandler } from './$types';

export const GET: RequestHandler = (event) =>
  CollectionArchiveProxy.forward(event);
