<script lang="ts">
  import { VideoPlayer, clip } from '@slink/feature/Video';

  import type { VideoItem } from '@slink/api/Response';

  import type { SlideProps } from '../types';

  let { item, active }: SlideProps<VideoItem> = $props();
</script>

<div
  class="@container-[size] flex size-full items-center justify-center [--limit:100cqh]"
>
  {#key active}
    <VideoPlayer {...clip(item)} />
  {/key}
</div>
