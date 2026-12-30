<script lang="ts">
  import type { ResourceItem } from '@slink/api/Response';

  import { tile } from '../tiles';
  import type { TileProps } from '../types';

  let { item, ...rest }: TileProps<ResourceItem> = $props();

  const Content = $derived(tile(item));
</script>

<Content {item} {...rest} />
