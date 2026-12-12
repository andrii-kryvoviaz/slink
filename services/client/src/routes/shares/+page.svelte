<script lang="ts">
  import { EmptyState, GhostRows, ShareSkeleton } from '@slink/feature/Layout';
  import {
    ActionsCell,
    SharesFilterBar,
    columns,
    shareRowClass,
  } from '@slink/feature/Share/MyShares';
  import { Subtitle, Title } from '@slink/feature/Text';
  import * as Feed from '@slink/feeds/core';
  import { Button } from '@slink/ui/components/button';
  import { DataTable } from '@slink/ui/components/data-table';

  import { fade } from 'svelte/transition';

  import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

  import * as listings from '@slink/lib/state/feed/listings';
  import { Shares, expiry } from '@slink/lib/state/feed/shares.svelte';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();

  const shares = new Shares();
  const { feed } = listings.shares.open(data, { filter: () => shares.scope });
</script>

<svelte:head>
  <title>My Shares | Slink</title>
</svelte:head>

{#snippet menu(share: ShareListItemResponse)}
  <ActionsCell
    {share}
    onUnpublished={(id) => feed.remove([id])}
    onExpiration={(date) => feed.update(share.shareId, expiry(date))}
    onPassword={(required) =>
      feed.update(share.shareId, { requiresPassword: required })}
  />
{/snippet}

<Feed.Root {feed}>
  <main in:fade={{ duration: 500 }} class="min-h-full">
    <div class="flex flex-col gap-5 px-4 py-6 sm:px-6 w-full">
      <header in:fade={{ duration: 400, delay: 100 }} class="min-w-0">
        <Title>My Shares</Title>
        <Subtitle>
          Manage links you have shared from images and collections
        </Subtitle>
      </header>

      <SharesFilterBar
        filters={shares.filters}
        active={shares.active}
        onChange={shares.change}
        onClear={() => shares.clear()}
      />

      <Feed.Layout mode="table">
        <Feed.Table is="table" columns={columns(menu)}>
          {#snippet children(sharesTable)}
            <DataTable
              table={sharesTable}
              isLoading={feed.status.loading}
              rowClass={shareRowClass}
            />
          {/snippet}
        </Feed.Table>
        <Feed.Toolbar sizes={[10, 20, 50, 100]} />
        <Feed.Content>
          {#snippet loading()}
            <ShareSkeleton count={feed.pages.size} />
          {/snippet}
          {#snippet empty()}
            {#if shares.active > 0}
              <EmptyState
                kind="no-results"
                icon="heroicons:funnel"
                title="No shares match these filters"
                description="Try adjusting your filters or search term."
              >
                {#snippet action()}
                  <Button
                    variant="outline"
                    size="sm"
                    rounded="lg"
                    onclick={() => shares.clear()}
                  >
                    Clear filters
                  </Button>
                {/snippet}
              </EmptyState>
            {:else}
              <EmptyState
                kind="first-use"
                title="No shares yet"
                description="Publish a link from any image or collection to track it here."
              >
                {#snippet preview()}
                  <GhostRows />
                {/snippet}
                {#snippet action()}
                  <Button
                    variant="primary"
                    size="md"
                    rounded="lg"
                    href="/history"
                  >
                    Go to my images
                  </Button>
                {/snippet}
              </EmptyState>
            {/if}
          {/snippet}
        </Feed.Content>
      </Feed.Layout>
    </div>
  </main>
</Feed.Root>
