<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import { Actions } from '@slink/feature/Media';
  import * as Control from '@slink/ui/components/control';

  import type { MediaItem } from '@slink/api/Response';

  import { historyItemActionsVariants } from './HistoryView.theme';
  import Toolbar from './Toolbar.svelte';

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
  <Actions.Root {item}>
    <div class={theme.bar()}>
      <Toolbar responsive={layout === 'table'} />
    </div>
    {#if layout === 'list'}
      <div class={theme.menu()}>
        <Control.Menu label="Media actions">
          <Actions.Download />
          <Actions.Collection />
          <Actions.Tag />
          <Actions.Formats />
          <Actions.Visibility />
          <Actions.Delete />
        </Control.Menu>
      </div>
    {/if}
  </Actions.Root>
</StopPropagation>
