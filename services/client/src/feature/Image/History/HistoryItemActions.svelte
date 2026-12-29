<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import { HistoryActionsToolbar } from '@slink/feature/Image';

  import type { MediaItem } from '@slink/api/Response';

  import HistoryActionsMenu from './HistoryActionsMenu.svelte';
  import { historyItemActionsVariants } from './HistoryView.theme';

  interface Props {
    item: MediaItem;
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

  const theme = $derived(
    historyItemActionsVariants({ layout, hoverReveal, selectionMode }),
  );
</script>

<StopPropagation>
  <div class={theme.bar()}>
    <HistoryActionsToolbar image={item} responsive={layout === 'table'} />
  </div>
  {#if layout === 'list'}
    <div class={theme.menu()}>
      <HistoryActionsMenu image={item} />
    </div>
  {/if}
</StopPropagation>
