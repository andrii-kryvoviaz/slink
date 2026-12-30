<script lang="ts">
  import { LazyImage } from '@slink/ui/components/lazy-image';

  import Icon from '@iconify/svelte';

  import type { CollectionItem } from '@slink/api/Response';

  import { cn } from '@slink/utils/ui';

  import type { TileProps } from '../types';

  let { item, ...rest }: TileProps<CollectionItem> = $props();
</script>

<LazyImage
  src={item.collection.coverUrl}
  alt={item.collection.name}
  class="h-full w-full object-cover"
  containerClass={cn('overflow-hidden bg-muted', rest.class)}
>
  {#snippet placeholder()}
    <Icon
      icon="ph:folder-simple-duotone"
      class="h-12 w-12 text-foreground-subtle"
    />
  {/snippet}
</LazyImage>
