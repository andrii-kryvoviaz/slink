<script lang="ts">
  import StorageUsageDisplay from '@slink/feature/Storage/StorageUsageWidget/StorageUsageDisplay.svelte';
  import * as HoverCard from '@slink/ui/components/hover-card/index.js';
  import { State as Model } from '@slink/ui/components/sidebar/index.js';

  import { page } from '$app/state';
  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { StorageUsageResponse } from '@slink/api/Resources/StorageResource';

  import { use } from '@slink/lib/state';
  import { resource } from '@slink/lib/state/core/resource.svelte';

  const current = use(Model);
  const usage = resource(
    () => ({ stream: page.data.storage }),
    async (_signal, { stream }) => (await stream) ?? null,
  );
</script>

{#snippet display(data: StorageUsageResponse | null, error: string | null)}
  {#if current.state === 'expanded'}
    <div in:fade={{ duration: 300, delay: 200 }}>
      <StorageUsageDisplay {data} {error} />
    </div>
  {/if}
  <div class="hidden group-data-[collapsible=icon]:block">
    <HoverCard.Root openDelay={200} closeDelay={100}>
      <HoverCard.Trigger
        class="flex w-full items-center gap-2 overflow-hidden rounded-md p-2 text-left text-sm transition-all duration-300 ease-out text-foreground-muted hover:bg-sidebar-hover hover:text-on-sidebar-hover justify-center size-8"
      >
        <Icon icon="heroicons:server" class="size-4 shrink-0" />
      </HoverCard.Trigger>
      <HoverCard.Content side="right" align="end" class="w-80 border-0 p-0">
        <StorageUsageDisplay {data} {error} />
      </HoverCard.Content>
    </HoverCard.Root>
  </div>
{/snippet}

{#if page.data.storage}
  {@const result = usage.value}
  {#if result && 'failed' in result}
    {@render display(null, 'Failed to load storage usage')}
  {:else if result?.usage}
    {@render display(result.usage, null)}
  {/if}
{/if}
