import type {
  ShareExpiryFilter,
  ShareListQuery,
  ShareProtectionFilter,
} from '@slink/api/Response/Share/ShareListItemResponse';

import { timing } from '@slink/lib/state/core/feed/Feed.svelte';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { debounce, key } from '@slink/lib/state/core/operation';

export type Scope = Pick<
  ShareListQuery,
  'searchTerm' | 'expiry' | 'protection' | 'type'
>;

export type Filters = {
  expiry: ShareExpiryFilter;
  protection: ShareProtectionFilter;
  type: NonNullable<ShareListQuery['type']>;
  search: string;
};

const defaults: Filters = {
  expiry: 'any',
  protection: 'any',
  type: 'all',
  search: '',
};

export class Shares {
  private overrides = $state.raw<Partial<Filters>>({});
  readonly filters = $derived({ ...defaults, ...this.overrides });
  readonly active = $derived(Object.keys(this.overrides).length);
  private term = $state(defaults.search);
  readonly search = mutation((term: string) => {
    this.term = term;
  }).pipe(
    key(() => 'search'),
    debounce(timing.search),
  );

  readonly scope = $derived.by((): Scope => {
    const { expiry, protection, type } = this.filters;
    return { expiry, protection, type, searchTerm: this.term };
  });

  change = <K extends keyof Filters>(key: K, value: Filters[K]) => {
    if (this.filters[key] === value) return;
    const overrides = { ...this.overrides };
    if (value === defaults[key]) delete overrides[key];
    else overrides[key] = value;
    this.overrides = overrides;
    if (key === 'search') this.search(this.filters.search).catch(() => {});
  };

  clear() {
    if (!this.active) return;
    this.search.cancel();
    this.overrides = {};
    this.term = defaults.search;
  }
}
