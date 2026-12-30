<script lang="ts" generics="T extends { id: string }">
  import type { Snippet } from 'svelte';

  import { fade, fly } from 'svelte/transition';

  import type { Selection } from '@slink/lib/state/core/selection.svelte';

  import { Key, cn } from '@slink/utils/ui';

  interface Props {
    item: T;
    selection?: Selection<T>;
    cardClass: (isSelected: boolean) => string;
    flyDelay?: number;
    children: Snippet<[boolean]>;
  }

  let { item, selection, cardClass, flyDelay, children }: Props = $props();

  const isSelected = $derived(selection?.has(item.id) ?? false);

  const select = (e: Event) => {
    e.preventDefault();
    selection?.select(item.id);
  };

  const handleKeydown = (e: KeyboardEvent) => {
    if (e.key !== Key.Enter) return;
    select(e);
  };

  const articleProps = $derived({
    class: cn(cardClass(isSelected), 'cursor-pointer'),
    onclick: select,
    onkeydown: handleKeydown,
    role: 'button' as const,
    tabindex: 0,
    'data-selectable': true,
    'data-selecting': selection?.selecting || undefined,
  });
</script>

{#if flyDelay !== undefined}
  <article
    in:fly={{ y: 20, duration: 300, delay: flyDelay }}
    out:fade={{ duration: 200 }}
    {...articleProps}
  >
    {@render children(isSelected)}
  </article>
{:else}
  <article {...articleProps}>
    {@render children(isSelected)}
  </article>
{/if}
