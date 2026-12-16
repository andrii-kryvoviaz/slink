<script lang="ts">
  import { Listing } from '@slink/feeds/core/context';
  import type { Snippet } from 'svelte';

  import type { ViewMode } from '@slink/lib/settings';
  import { use } from '@slink/lib/state/use';

  import Failure from './Failure.svelte';
  import More from './More.svelte';
  import * as layout from './state.svelte';

  interface Props {
    children?: Snippet;
    loading?: Snippet<[ViewMode | undefined]>;
    empty?: Snippet;
    failure?: Snippet;
    more?: Snippet;
  }

  let { children, loading, empty, failure, more }: Props = $props();

  const { feed } = use(Listing);
  const state = use(layout.Layout, { optional: true });
  const body = $derived(children ?? state?.active?.body);
  const filled = $derived(feed.items.length > 0);
</script>

{#if feed.skeleton.isVisible && loading}
  {@render loading(state?.mode())}
{:else if feed.isEmpty && empty}
  {@render empty()}
{:else}
  {#if filled}
    {@render body?.()}
  {/if}
  {#if feed.status.error !== undefined}
    {#if failure && !filled}
      {@render failure()}
    {:else}
      <Failure />
    {/if}
  {:else if feed.more && !state?.paged}
    {#if more}
      {@render more()}
    {:else}
      <More />
    {/if}
  {/if}
{/if}
