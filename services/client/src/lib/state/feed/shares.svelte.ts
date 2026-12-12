import { Debounced } from 'runed';

import type {
  ShareExpiryFilter,
  ShareListItemResponse,
  ShareListQuery,
  ShareProtectionFilter,
  ShareTypeFilter,
} from '@slink/api/Response/Share/ShareListItemResponse';

import { timing } from '@slink/lib/state/core/feed/Feed.svelte';

export type Scope = Pick<
  ShareListQuery,
  'searchTerm' | 'expiry' | 'protection' | 'type'
>;

export type Filters = {
  expiry: ShareExpiryFilter;
  protection: ShareProtectionFilter;
  type: ShareTypeFilter;
  search: string;
};

const defaults: Filters = {
  expiry: 'any',
  protection: 'any',
  type: 'all',
  search: '',
};

export function expiry(
  expiresAt: string | null,
): Pick<ShareListItemResponse, 'expiresAt' | 'isExpired'> {
  const isExpired =
    expiresAt !== null && new Date(expiresAt).getTime() < Date.now();
  return { expiresAt, isExpired };
}

export class Shares {
  private overrides = $state.raw<Partial<Filters>>({});
  readonly filters = $derived({ ...defaults, ...this.overrides });
  readonly active = $derived(Object.keys(this.overrides).length);
  private readonly term = new Debounced(
    () => this.filters.search,
    timing.search,
  );

  readonly scope = $derived.by((): Scope => {
    const { expiry, protection, type } = this.filters;
    return { expiry, protection, type, searchTerm: this.term.current };
  });

  change = <K extends keyof Filters>(key: K, value: Filters[K]) => {
    if (this.filters[key] === value) return;
    const overrides = { ...this.overrides };
    if (value === defaults[key]) delete overrides[key];
    else overrides[key] = value;
    this.overrides = overrides;
  };

  clear() {
    if (!this.active) return;
    this.overrides = {};
    this.term.setImmediately(defaults.search);
  }
}
