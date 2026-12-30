<script lang="ts">
  import type { ImageItem } from '@slink/api/Response';

  import { PreviewUrl } from '@slink/utils/url';

  import type { HeroProps } from '../types';
  import Caption from './Caption.svelte';
  import Tile from './Tile.svelte';

  let { item, frame }: HeroProps<ImageItem> = $props();

  const preview = $derived(
    PreviewUrl.image(item.media.fileName, { width: 1600, format: 'webp' }),
  );
</script>

{#snippet content()}
  <Tile {item} src={preview} fetchpriority="high" class="rounded-md border">
    <Caption media={item.media} />
  </Tile>
{/snippet}

{@render frame(content)}
