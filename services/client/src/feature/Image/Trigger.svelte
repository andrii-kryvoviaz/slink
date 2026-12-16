<script lang="ts">
  import type { ImageListingItem } from '@slink/api/Response';

  import { Viewer } from '@slink/lib/state/PostViewerState.svelte';
  import { use } from '@slink/lib/state/use';

  interface Props {
    image: ImageListingItem;
  }

  let { image }: Props = $props();

  const viewer = use(Viewer);

  const label = $derived(
    image.attributes.alt?.trim() ||
      image.attributes.description?.trim() ||
      image.attributes.fileName,
  );
</script>

<button
  type="button"
  data-slot="media-trigger"
  class="absolute inset-0 z-10 h-full w-full rounded-[inherit] enabled:cursor-pointer focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
  aria-label={['View image', label].join(' ')}
  onclick={() => viewer.open(image.id)}
></button>
