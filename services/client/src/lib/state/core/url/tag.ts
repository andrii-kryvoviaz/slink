import type { Codec } from '@slink/lib/state/core/url.svelte';

import {
  type TagFilterParams,
  tagFilterUtils,
} from '@slink/utils/tag/tagFilterUrl';

export const tagFilter: Codec<TagFilterParams> = {
  read: (url) => tagFilterUtils.read(url),
  write: (url, filter) => new URL(tagFilterUtils.write(url, filter), url),
};
