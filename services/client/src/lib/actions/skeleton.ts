import type { Attachment } from 'svelte/attachments';

import type { SkeletonConfig } from '@slink/lib/state/core/SkeletonConfig.svelte';
import type { Feed } from '@slink/lib/state/core/feed/Feed.svelte';

export function skeleton(
  feed: Pick<Feed<object>, 'skeleton'>,
  config: Partial<SkeletonConfig>,
): Attachment<HTMLElement> {
  return () => feed.skeleton.configure(config);
}
