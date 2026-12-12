<script lang="ts" generics="T extends { id: string }">
  import { cva } from 'class-variance-authority';

  import type { Selection } from '@slink/lib/state/core/selection.svelte';

  import { cn } from '@slink/utils/ui';

  import OverlayCheckbox from './overlay-checkbox.svelte';

  const selectionCheckboxVariants = cva(
    'absolute top-2 left-2 z-20 transition-opacity duration-150',
    {
      variants: {
        selectionMode: {
          true: 'opacity-100',
          false:
            'opacity-0 [@media(hover:hover)]:group-hover:opacity-100 [@media(hover:none)]:hidden',
        },
      },
      defaultVariants: {
        selectionMode: false,
      },
    },
  );

  interface Props {
    item: T;
    selection?: Selection<T>;
    labels?: { select: string; deselect: string };
    class?: string;
  }

  let {
    item,
    selection,
    labels = { select: 'Select item', deselect: 'Deselect item' },
    class: className,
  }: Props = $props();

  const isSelectionMode = $derived(selection?.selecting ?? false);
  const isSelected = $derived(selection?.has(item.id) ?? false);
  const ariaLabel = $derived.by(() => {
    if (isSelected) return labels.deselect;
    return labels.select;
  });

  const select = (e: MouseEvent) => {
    e.stopPropagation();
    e.preventDefault();
    selection?.select(item.id);
  };
</script>

<button
  type="button"
  onclick={select}
  class={cn(
    selectionCheckboxVariants({ selectionMode: isSelectionMode }),
    className,
  )}
  aria-label={ariaLabel}
>
  <OverlayCheckbox selected={isSelected} />
</button>
