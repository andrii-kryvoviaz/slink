<script lang="ts">
  import { CollectionChips } from '@slink/feature/Collection';
  import { TagChips } from '@slink/feature/Tag';

  import type { MediaItem } from '@slink/api/Response';

  interface Props {
    item: MediaItem;
  }

  let { item }: Props = $props();
</script>

<div class="flex flex-col gap-1">
  {#if item.tags && item.tags.length > 0}
    <TagChips
      variant="neon"
      showCount={false}
      removable={false}
      tags={item.tags}
      maxVisible={3}
      disableHover
    />
  {/if}
  {#if item.collections && item.collections.length > 0}
    <CollectionChips collections={item.collections} maxVisible={3} />
  {/if}
</div>
