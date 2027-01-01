<script lang="ts">
  import { EditableText } from '@slink/feature/Text';

  import Icon from '@iconify/svelte';

  import type { MediaItem } from '@slink/api/Response';

  import { use } from '@slink/lib/state';
  import { Library } from '@slink/lib/state/entity';

  let { item }: { item: MediaItem } = $props();

  const media = use(Library).item(() => item.id);
</script>

<EditableText
  value={item.description ?? ''}
  placeholder="Add a description..."
  emptyText="Click to add a description..."
  isLoading={media.description.pending}
  on={{ change: media.description }}
>
  {#snippet header({ isLoading })}
    <div class="flex items-center gap-2 mb-1.5">
      <span class="text-lg font-semibold text-foreground">Description</span>
      {#if isLoading}
        <Icon
          icon="lucide:loader-2"
          class="h-3.5 w-3.5 text-foreground-muted animate-spin"
        />
      {/if}
    </div>
  {/snippet}
</EditableText>
