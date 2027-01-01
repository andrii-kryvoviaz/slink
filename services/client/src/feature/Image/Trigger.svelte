<script lang="ts">
  import type { MediaItem } from '@slink/api/Response';

  import { use } from '@slink/lib/state';
  import { Viewer } from '@slink/lib/state/PostViewerState.svelte';

  interface Props {
    image: MediaItem;
  }

  let { image }: Props = $props();

  const viewer = use(Viewer);

  const label = $derived(
    image.media.alt?.trim() ||
      image.description?.trim() ||
      image.media.fileName,
  );
</script>

<button
  type="button"
  data-slot="media-trigger"
  class="absolute inset-0 z-10 h-full w-full rounded-[inherit] enabled:cursor-pointer focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
  aria-label={['View media', label].join(' ')}
  onclick={() => viewer.open(image.id)}
></button>
