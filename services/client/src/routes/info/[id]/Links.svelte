<script lang="ts">
  import { Card, ImageSharesPanel } from '@slink/feature/Image';
  import * as Feed from '@slink/feeds/core';

  import * as listings from '@slink/lib/state/feed/listings';

  import type { ImageInfoPageState } from './ImageInfoPageState.svelte';

  let { state }: { state: ImageInfoPageState } = $props();

  const { feed } = listings.links.open(
    { listing: null },
    { filter: () => state.image.id },
  );
</script>

<Feed.Root {feed}>
  <Card
    image={state.image}
    filter={state.selectedFilter}
    previewUrl={state.thumbnailPreview}
    onFilterChange={state.image.supportsResize
      ? state.handleFilterChange
      : undefined}
    resizeParams={state.unsignedParams}
    onPublished={() => feed.restart()}
  />

  <Feed.Content>
    {#snippet more()}{/snippet}
    <ImageSharesPanel
      items={feed.items}
      onUnpublished={(id) => feed.remove([id])}
    />
  </Feed.Content>
</Feed.Root>
