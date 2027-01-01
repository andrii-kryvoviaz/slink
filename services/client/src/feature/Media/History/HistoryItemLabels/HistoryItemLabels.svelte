<script lang="ts">
  import { CollectionChips } from '@slink/feature/Collection';
  import { TagChips } from '@slink/feature/Tag';

  import type { MediaItem } from '@slink/api/Response';

  interface Props {
    item: MediaItem;
    maxVisible: number;
  }

  let { item, maxVisible }: Props = $props();
</script>

{#if (item.tags?.length ?? 0) > 0 || (item.collections?.length ?? 0) > 0}
  <div class="flex flex-wrap items-center gap-2">
    {#if item.tags && item.tags.length > 0}
      <TagChips
        variant="neon"
        showCount={false}
        removable={false}
        tags={item.tags}
        {maxVisible}
      />
    {/if}
    {#if item.collections && item.collections.length > 0}
      <CollectionChips collections={item.collections} {maxVisible} />
    {/if}
  </div>
{/if}
