<script lang="ts">
  import { Command as CommandPrimitive } from 'bits-ui';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Search } from './context.svelte';
  import {
    type FilterScrollMaxHeight,
    filterScrollVariants,
  } from './filter.theme';

  interface Props {
    class?: string;
    maxHeight?: FilterScrollMaxHeight;
    children?: Snippet;
  }

  let { class: className, maxHeight = 'lg', children }: Props = $props();

  const current = use(Search, { optional: true });

  const scrollClass = $derived(
    cn(filterScrollVariants({ maxHeight }), className),
  );
</script>

{#if current?.autocomplete}
  <CommandPrimitive.List class={scrollClass}>
    {@render children?.()}
  </CommandPrimitive.List>
{:else}
  <div class={scrollClass}>
    {@render children?.()}
  </div>
{/if}
