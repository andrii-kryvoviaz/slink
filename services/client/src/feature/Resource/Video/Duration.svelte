<script lang="ts">
  import {
    overlayBadgeContainerTheme,
    overlayBadgeValueTheme,
  } from '@slink/feature/Media/OverlayBadge.theme';

  import { formatDuration } from '@slink/utils/time/duration';
  import { cn } from '@slink/utils/ui';

  let { seconds }: { seconds: number } = $props();
</script>

<div
  class={cn(
    overlayBadgeContainerTheme(),
    'absolute left-2 top-2 transition-opacity duration-200 @[6rem]:in-data-selectable:group-hover:opacity-0 @[6rem]:in-data-selecting:opacity-0 @max-[6rem]:bottom-0 @max-[6rem]:left-auto @max-[6rem]:right-0 @max-[6rem]:top-auto @max-[6rem]:px-0.5 @max-[6rem]:py-0 @max-[4rem]:hidden',
  )}
>
  <span class={cn(overlayBadgeValueTheme(), '@max-[6rem]:text-[9px]')}>
    {formatDuration(seconds)}
  </span>
</div>
