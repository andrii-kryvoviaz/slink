<script lang="ts">
  import { bytesToSize } from '#lib/utils/bytesConverter.js';
  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { ImageItem } from '@slink/api/Response';

  import { features } from '@slink/lib/settings/features.svelte';
  import { label } from '@slink/lib/settings/formats';

  let { media }: { media: ImageItem['media'] } = $props();
</script>

<div
  class="absolute bottom-3 left-3 right-3 flex flex-wrap items-center justify-between gap-2 bg-scrim/40 dark:bg-scrim/60 backdrop-blur-md rounded-lg px-3 py-2 text-xs text-on-surface-inverse/90"
  in:fade={{ duration: 200, delay: 100 }}
>
  <div class="flex flex-wrap items-center gap-2 min-w-0">
    <div class="flex items-center gap-1 whitespace-nowrap">
      <Icon
        icon="heroicons:photo"
        class="w-3 h-3 text-on-surface-inverse/70 shrink-0"
      />
      <span class="font-medium">{media.width}×{media.height}</span>
    </div>
    {#if media.mimeType}
      <div class="flex items-center gap-1 whitespace-nowrap">
        <Icon
          icon="heroicons:document"
          class="w-3 h-3 text-on-surface-inverse/70 shrink-0"
        />
        <span class="font-medium">
          {label(features.formats, media.mimeType)}
        </span>
      </div>
    {/if}
  </div>

  {#if media.size}
    <div class="flex items-center gap-1 whitespace-nowrap">
      <Icon
        icon="heroicons:arrow-down-tray"
        class="w-3 h-3 text-on-surface-inverse/70 shrink-0"
      />
      <span class="font-medium">{bytesToSize(media.size)}</span>
    </div>
  {/if}
</div>
