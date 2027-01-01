<script lang="ts">
  import { Card, SharesPanel } from '@slink/feature/Media';
  import * as Feed from '@slink/feeds/core';

  import * as listings from '@slink/lib/state/feed/listings';

  import type { InfoState } from './InfoState.svelte';

  let { state }: { state: InfoState } = $props();

  const { feed } = listings.links.open(
    { listing: null },
    { filter: () => state.item.id },
  );
</script>

<Feed.Root {feed}>
  <Card
    item={state.item}
    filter={state.selectedFilter}
    previewUrl={state.thumbnailPreview}
    onFilterChange={state.item.supportsResize
      ? state.handleFilterChange
      : undefined}
    resizeParams={state.unsignedParams}
    onPublished={() => feed.restart()}
  />

  <Feed.Content>
    {#snippet more()}{/snippet}
    <SharesPanel items={feed.items} />
  </Feed.Content>
</Feed.Root>
