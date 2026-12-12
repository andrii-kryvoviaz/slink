import type { TagListRequest } from '@slink/api/Resources/TagResource';

import type { ViewMode } from '@slink/lib/settings';

export function query(mode: ViewMode, options: TagListRequest): TagListRequest {
  const searchTerm = options.searchTerm?.trim() || undefined;
  if (mode === 'tree') {
    const tree = {
      includeChildren: false,
      orderBy: 'name',
      order: 'asc',
    } as const;
    if (!searchTerm) return { ...tree, rootOnly: true };
    return {
      ...tree,
      searchTerm,
      page: options.page ?? 1,
      limit: options.limit,
    };
  }
  return {
    page: 1,
    orderBy: 'updatedAt',
    order: 'desc',
    includeChildren: true,
    ...options,
    searchTerm,
  };
}
