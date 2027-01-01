<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import { Masonry } from '@slink/feature/Layout';
  import {
    Actions,
    ViewCountBadge,
    VisibilityBadge,
  } from '@slink/feature/Media';
  import { Tile } from '@slink/feature/Resource';
  import { SelectableCard } from '@slink/ui/components/card';
  import { SelectionCheckbox } from '@slink/ui/components/checkbox';
  import { Link } from '@slink/ui/components/link';

  import { PreviewUrl } from '@slink/utils/url';

  import Summary from '../../Summary/Summary.svelte';
  import { cardVariants } from '../../View.theme';
  import { HistoryItemLabels } from '../HistoryItemLabels';
  import { actionBarVisibilityVariants } from '../HistoryView.theme';
  import type { HistoryViewProps } from '../HistoryView.types';
  import Toolbar from '../Toolbar.svelte';

  let { items = [], selection }: HistoryViewProps = $props();
</script>

<Masonry
  {items}
  columns={{
    xs: 1,
    sm: 2,
    md: 2,
    lg: 3,
    xl: 4,
  }}
>
  {#snippet itemTemplate(item)}
    <SelectableCard
      {item}
      {selection}
      flyDelay={Math.random() * 100}
      cardClass={(selected) => cardVariants({ selected })}
    >
      <div class="relative @container">
        <SelectionCheckbox
          {item}
          {selection}
          labels={{ select: 'Select media', deselect: 'Deselect media' }}
        />
        <div class="block overflow-hidden">
          <Tile
            {item}
            src={PreviewUrl.image(item.media.fileName, {
              width: 400,
              format: 'webp',
            })}
            class="transition-transform duration-300 group-hover:scale-105 motion-reduce:transform-none motion-reduce:transition-none"
          />
        </div>

        <div class="absolute bottom-2 left-2 flex items-center gap-1.5">
          <VisibilityBadge isPublic={item.isPublic} variant="overlay" compact />
          <ViewCountBadge count={item.views} variant="overlay" />
        </div>

        <StopPropagation>
          <div
            class={actionBarVisibilityVariants({
              selectionMode: selection?.selecting,
            })}
          >
            <Actions.Root {item}>
              <Toolbar />
            </Actions.Root>
          </div>
        </StopPropagation>
      </div>

      <div class="p-3 flex flex-col gap-2">
        <Link
          href={`/info/${item.id}`}
          class="font-mono text-xs font-medium text-foreground hover:text-accent transition-colors truncate block"
          title={item.media.fileName}
        >
          {item.media.fileName}
        </Link>

        <Summary {item} gap="sm" />

        <HistoryItemLabels {item} maxVisible={3} />
      </div>
    </SelectableCard>
  {/snippet}
</Masonry>
