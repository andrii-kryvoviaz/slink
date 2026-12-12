import type { Tag } from '@slink/api/Resources/TagResource';

import { routes, urlParamUtils } from '../url';

export interface TagFilterParams {
  tagIds: string[];
  requireAllTags: boolean;
}

export const tagFilterUtils = {
  read(url: string | URL): TagFilterParams {
    const params = urlParamUtils.create(url);
    return {
      tagIds: params.getArray('tagIds'),
      requireAllTags: params.getBoolean('requireAllTags'),
    };
  },
  write(url: string | URL, { tagIds, requireAllTags }: TagFilterParams) {
    const params = urlParamUtils.create(url).setArray('tagIds', tagIds);
    if (requireAllTags && tagIds.length) params.set('requireAllTags', true);
    else params.delete('requireAllTags');
    return params.buildUrl();
  },
  buildHistoryUrl(tag: Tag, requireAllTags = false) {
    const params = new URLSearchParams({ tagIds: tag.id });
    if (requireAllTags) params.set('requireAllTags', 'true');
    return `${routes.general.history}?${params}`;
  },
};
