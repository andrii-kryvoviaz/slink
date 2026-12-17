import { getRequestEvent } from '$app/server';

import type { Listing, Seed } from '@slink/lib/state/core/feed/Feed.svelte';
import type { Filtered, Plain } from '@slink/lib/state/feed/listing';

import { graceful } from '@slink/utils/async/graceful';
import { within } from '@slink/utils/async/late';

type Source<T extends object, F> = Pick<Filtered<T, F>, 'read'>;

export function read<T extends object>(
  listing: Pick<Plain<T>, 'read'>,
): Promise<Listing<T>>;
export function read<T extends object, F>(
  listing: Source<T, F>,
  filter: F,
): Promise<Listing<T>>;
export function read<T extends object, F>(
  listing: Source<T, F | undefined>,
  filter?: F,
) {
  const { locals, setHeaders } = getRequestEvent();
  setHeaders({ 'cache-control': 'private, no-store' });
  return listing.read(locals.api, locals.settings, filter);
}

export function first<T extends object>(
  listing: Pick<Plain<T>, 'read'>,
): Promise<Seed<T>>;
export function first<T extends object, F>(
  listing: Source<T, F>,
  filter: F,
): Promise<Seed<T>>;
export function first<T extends object, F>(
  listing: Source<T, F | undefined>,
  filter?: F,
) {
  return within(graceful<Listing<T> | null>(() => read(listing, filter), null));
}
