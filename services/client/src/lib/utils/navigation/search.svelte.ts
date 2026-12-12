import { Debounced } from 'runed';

import { afterNavigate } from '$app/navigation';

import { timing } from '@slink/lib/state/core/feed/Feed.svelte';

import { type SearchFilter, urlParamUtils } from '@slink/utils/url';

import { replaceUrl } from './urlNavigator';

export class Search {
  private draft = $state('');
  private readonly debounced: Debounced<string>;

  constructor(
    term: string,
    private readonly reset?: () => void,
  ) {
    this.draft = term.trim();
    this.debounced = new Debounced(() => this.draft, timing.search);
    afterNavigate(({ from, to }) => {
      if (!from || !to || from.route.id !== to.route.id) return;
      const term = urlParamUtils.term(to.url.href);
      if (term !== urlParamUtils.term(from.url.href)) this.current = term;
    });
  }

  get current() {
    return this.draft;
  }

  set current(value: string) {
    if (this.draft === value) return;
    this.draft = value;
    this.reset?.();
  }

  get settled() {
    return this.debounced.current;
  }
}

export async function update(
  href: string,
  { searchTerm, searchBy = 'user' }: SearchFilter = {},
) {
  const url = new URL(href);
  const params = url.searchParams;
  const term = searchTerm?.trim();
  if (term) {
    if (params.get('search') === term && params.get('searchBy') === searchBy)
      return;
    params.set('search', term);
    params.set('searchBy', searchBy);
  } else {
    if (!params.has('search') && !params.has('searchBy')) return;
    params.delete('search');
    params.delete('searchBy');
  }
  await replaceUrl(url.pathname + url.search + url.hash, { reset: false });
}
