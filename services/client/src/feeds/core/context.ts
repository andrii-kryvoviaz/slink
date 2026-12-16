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

export class Listing {
  constructor(private readonly props: Scope) {
    if (!props) throw new Error('Feed components require Feed.Root.');
  }
  get feed() {
    return this.props.feed;
  }
  get table() {
    return this.props.table;
  }
}
