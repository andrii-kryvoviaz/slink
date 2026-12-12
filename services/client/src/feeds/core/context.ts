import { createContext } from 'svelte';

import type { Feed } from '@slink/lib/state/core/feed/Feed.svelte';

export interface Scope {
  readonly feed: Pick<
    Feed<object, unknown>,
    | 'connect'
    | 'id'
    | 'items'
    | 'more'
    | 'next'
    | 'page'
    | 'pages'
    | 'ready'
    | 'retry'
    | 'skeleton'
    | 'status'
    | 'table'
    | 'replacing'
    | 'isEmpty'
  >;
  readonly table?: Feed<object, unknown>['table'];
}

export const [use, provide, present] = createContext<Scope>();
