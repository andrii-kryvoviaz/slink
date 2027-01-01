<script lang="ts">
  import type { ImageItem } from '@slink/api/Response';

  import type { SlideProps } from '../types';
  import Open from './Open.svelte';
  import Tile from './Tile.svelte';

  let { item }: SlideProps<ImageItem> = $props();
</script>

<Tile
  {item}
  fit="contain"
  class="max-h-full max-w-full rounded-md border shadow-2xl"
>
  <Open href={item.media.url} />
</Tile>
