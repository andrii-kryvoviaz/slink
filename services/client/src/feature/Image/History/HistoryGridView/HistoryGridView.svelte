<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import {
    HistoryActionsToolbar,
    ImagePlaceholder,
    ViewCountBadge,
    VisibilityBadge,
  } from '@slink/feature/Image';
  import { Masonry } from '@slink/feature/Layout';
  import { SelectableCard } from '@slink/ui/components/card';
  import { SelectionCheckbox } from '@slink/ui/components/checkbox';
  import { Link } from '@slink/ui/components/link';

  import { PreviewUrl } from '@slink/utils/url';

  import ImageMetadata from '../../ImageMetadata/ImageMetadata.svelte';
  import { imageCardVariants } from '../../ImageView.theme';
  import { HistoryItemLabels } from '../HistoryItemLabels';
  import {
    actionBarVisibilityVariants,
    createActionBarImage,
  } from '../HistoryView.theme';
  import type { HistoryViewProps } from '../HistoryView.types';

  let { items = [], selection }: HistoryViewProps = $props();

  const isSelectionMode = $derived(selection?.selecting ?? false);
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
      cardClass={(selected) => imageCardVariants({ selected })}
    >
      <div class="relative @container">
        <SelectionCheckbox
          {item}
          {selection}
          labels={{ select: 'Select image', deselect: 'Deselect image' }}
        />
        <div class="block overflow-hidden">
          <ImagePlaceholder
            src={PreviewUrl.image(item.attributes.fileName, {
              width: 400,
              format: 'webp',
            })}
            alt={item.attributes.alt}
            metadata={item.metadata}
            showMetadata={false}
            showOpenInNewTab={false}
            rounded={false}
            class="transition-transform duration-300 group-hover:scale-105 motion-reduce:transform-none motion-reduce:transition-none"
          />
        </div>

        <div class="absolute bottom-2 left-2 flex items-center gap-1.5">
          <VisibilityBadge
            isPublic={item.attributes.isPublic}
            variant="overlay"
            compact
          />
          <ViewCountBadge count={item.attributes.views} variant="overlay" />
        </div>

        <StopPropagation>
          <div
            class={actionBarVisibilityVariants({
              selectionMode: isSelectionMode,
            })}
          >
            <HistoryActionsToolbar image={createActionBarImage(item)} />
          </div>
        </StopPropagation>
      </div>

      <div class="p-3 flex flex-col gap-2">
        <Link
          href={`/info/${item.id}`}
          class="font-mono text-xs font-medium text-foreground hover:text-accent transition-colors truncate block"
          title={item.attributes.fileName}
        >
          {item.attributes.fileName}
        </Link>

        <ImageMetadata {item} gap="sm" />

        <HistoryItemLabels {item} maxVisible={3} />
      </div>
    </SelectableCard>
  {/snippet}
</Masonry>
