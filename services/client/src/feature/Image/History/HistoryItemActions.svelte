<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import { HistoryActionsToolbar } from '@slink/feature/Image';

  import type { ImageListingItem } from '@slink/api/Response';

  import HistoryActionsMenu from './HistoryActionsMenu.svelte';
  import {
    createActionBarImage,
    historyItemActionsVariants,
  } from './HistoryView.theme';

  interface Props {
    item: ImageListingItem;
    layout?: 'table' | 'list';
    hoverReveal?: boolean;
    selectionMode?: boolean;
  }

  let {
    item,
    layout = 'table',
    hoverReveal = false,
    selectionMode = false,
  }: Props = $props();

  const image = $derived(createActionBarImage(item));
  const theme = $derived(
    historyItemActionsVariants({ layout, hoverReveal, selectionMode }),
  );
</script>

<StopPropagation>
  <div class={theme.bar()}>
    <HistoryActionsToolbar {image} responsive={layout === 'table'} />
  </div>
  {#if layout === 'list'}
    <div class={theme.menu()}>
      <HistoryActionsMenu {image} />
    </div>
  {/if}
</StopPropagation>
