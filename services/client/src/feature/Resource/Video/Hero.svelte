<script lang="ts">
  import Summary from '@slink/feature/Media/Summary/Summary.svelte';
  import { VideoPlayer, clip } from '@slink/feature/Video';

  import type { VideoItem } from '@slink/api/Response';

  import type { HeroProps } from '../types';

  let { item, frame }: HeroProps<VideoItem> = $props();
</script>

{#snippet content()}
  {#key item.id}
    <VideoPlayer {...clip(item)} />
  {/key}
{/snippet}

{@render frame(content)}
<div class="mt-3">
  <Summary {item} gap="md" showBookmarkCount={false} showDate={false} />
</div>
