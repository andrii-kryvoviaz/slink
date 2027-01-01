<script lang="ts">
  import { Loader } from '@slink/feature/Layout';
  import { Progress } from '@slink/ui/components/progress';
  import type { Snippet } from 'svelte';

  import { bytesToSize } from '#lib/utils/bytesConverter.js';
  import { className as cn } from '#lib/utils/ui/className.js';
  import Icon from '@iconify/svelte';

  import { text } from '@slink/lib/services/upload/failure';
  import type { Item, Status } from '@slink/lib/state/upload/Item.svelte';

  import { marks } from './Progress.theme';

  interface Props {
    item: Item;
    class?: string;
  }

  let { item, class: className }: Props = $props();

  const mark = $derived(marks[item.status]);

  const details: Record<Status, Snippet | null> = {
    pending: null,
    uploading,
    completed: null,
    failed,
    cancelled,
  };
</script>

{#snippet uploading()}
  <div class="mt-1">
    <Progress value={item.progress} size="sm" variant="subtle" />
  </div>
{/snippet}

{#snippet failed()}
  <p class="text-xs text-danger/80 mt-1 break-words">
    {#if item.error}{text(item.error)}{:else}Upload failed{/if}
  </p>
{/snippet}

{#snippet cancelled()}
  <p class="text-xs text-foreground-subtle mt-1 break-words">
    Upload cancelled
  </p>
{/snippet}

<div
  class={cn(
    'flex items-center gap-3 p-3 rounded-lg bg-muted/50 border border-border/50 backdrop-blur-sm',
    className,
  )}
>
  <div class="flex-shrink-0">
    {#if mark}
      <Icon {...mark} />
    {:else}
      <Loader variant="minimal" size="xs" />
    {/if}
  </div>

  <div class="flex-1 min-w-0">
    <div class="flex items-center justify-between">
      <p class="text-sm font-medium text-foreground truncate">
        {item.file.name}
      </p>
      <span class="text-xs text-foreground-muted ml-2">
        {bytesToSize(item.file.size)}
      </span>
    </div>

    {@render details[item.status]?.()}
  </div>
</div>
