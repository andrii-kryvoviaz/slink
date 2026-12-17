import type { Codec } from '@slink/lib/state/core/url.svelte';

import { type SearchFilter, urlParamUtils } from '@slink/utils/url';

export const searchFilter: Codec<SearchFilter> = {
  read: (url) => {
    const filter = urlParamUtils.fromPage(url).searchFilter();
    if (!filter.searchTerm?.trim()) return {};
    return filter;
  },
  write: (url, { searchTerm, searchBy = 'user' }) => {
    const next = new URL(url);
    const term = searchTerm?.trim();
    if (term) {
      next.searchParams.set('search', term);
      next.searchParams.set('searchBy', searchBy);
    } else {
      next.searchParams.delete('search');
      next.searchParams.delete('searchBy');
    }
    return next;
  },
};
