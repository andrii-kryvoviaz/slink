<script lang="ts">
  import {
    Actions,
    Batch,
    HistoryGridView,
    HistoryListView,
    SelectionActionBar,
  } from '@slink/feature/Image';
  import { createHistoryColumns } from '@slink/feature/Image/History/HistoryDataTable/columns.svelte';
  import {
    EmptyState,
    GhostPreview,
    HistorySkeleton,
    PageHeader,
    ViewModeToggle,
  } from '@slink/feature/Layout';
  import { TagFilter, TagMatchModeToggle } from '@slink/feature/Tag';
  import * as Feed from '@slink/feeds/core';
  import { Button } from '@slink/ui/components/button';
  import { DataTable } from '@slink/ui/components/data-table';
  import { FilterSummary } from '@slink/ui/components/filter';

  import { plural } from '#lib/utils/i18n/index.js';
  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { supportedViewModes } from '@slink/lib/settings';
  import { use } from '@slink/lib/state';
  import { Tags } from '@slink/lib/state/entity';
  import * as listings from '@slink/lib/state/feed/listings';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();

  const settings = $derived(data.settings);
  const { feed, filter, selection } = listings.history.open(data);
  use(Batch, selection);
  const columns = createHistoryColumns(selection, () => feed.items);

  let picked = $state.raw(data.selectedTags);
  const tags = use(Tags).resolve(
    () => filter.current.tagIds,
    data.selectedTags,
    () => picked,
  );
  const active = $derived(filter.current.tagIds.length > 0);

  function change(next: Tag[], requireAllTags: boolean) {
    picked = next;
    return filter.set({ tagIds: next.map((tag) => tag.id), requireAllTags });
  }

  function clear() {
    return change([], false);
  }

  function match(requireAllTags: boolean) {
    return filter.set({ ...filter.current, requireAllTags });
  }
</script>

<svelte:head>
  <title>Upload History | Slink</title>
</svelte:head>

<Feed.Root {feed}>
  <section>
    <div
      class="flex flex-col px-4 py-6 sm:px-6 w-full"
      class:pb-24={selection.count > 0}
    >
      <div in:fade={{ duration: 300 }}>
        <PageHeader size="md">
          {#snippet title()}Upload History{/snippet}
          {#snippet subtitle()}View and manage your uploaded images{/snippet}
          {#snippet actions()}
            <ViewModeToggle
              value={settings.history.viewMode}
              modes={supportedViewModes.history}
              on={{
                change: (mode) => {
                  settings.history.viewMode = mode;
                },
              }}
            />
          {/snippet}
          <div>
            <TagFilter
              selectedTags={tags.value ?? []}
              requireAllTags={filter.current.requireAllTags}
              onFilterChange={change}
              disabled={feed.status.loading}
              variant="neon"
            />

            <FilterSummary
              count={filter.current.tagIds.length}
              countLabel={plural(filter.current.tagIds.length, [
                '# tag',
                '# tags',
              ])}
              visible={active}
              onClear={clear}
              disabled={feed.status.loading}
              label="Filtering by"
            >
              {#snippet extras()}
                {#if filter.current.tagIds.length > 1}
                  <div
                    class="w-px h-3.5 bg-border-strong hidden sm:block"
                  ></div>
                  <TagMatchModeToggle
                    requireAllTags={filter.current.requireAllTags}
                    onChange={match}
                    disabled={feed.status.loading}
                  />
                {/if}
              {/snippet}
            </FilterSummary>
          </div>
        </PageHeader>
      </div>

      <Feed.Layout mode={settings.history.viewMode}>
        <Feed.Mode is="grid" pageSize={false}>
          <HistoryGridView items={feed.items} {selection} />
        </Feed.Mode>
        <Feed.Mode is="list" pageSize={false}>
          <HistoryListView items={feed.items} {selection} />
        </Feed.Mode>
        <Feed.Table is="table" {columns}>
          {#snippet children(historyTable)}
            <DataTable
              table={historyTable}
              isLoading={feed.status.loading}
              onRowClick={(item) => selection.select(item.id)}
            />
          {/snippet}
        </Feed.Table>
        <Feed.Toolbar />
        <Feed.Content>
          {#snippet loading(mode)}
            <HistorySkeleton count={12} viewMode={mode} />
          {/snippet}
          {#snippet empty()}
            {#if active}
              <EmptyState
                kind="no-results"
                icon="heroicons:funnel"
                title="No images match these tags"
                description="Try removing a tag, or clear all filters."
              >
                {#snippet action()}
                  <Button
                    variant="outline"
                    size="sm"
                    rounded="lg"
                    onclick={clear}
                  >
                    Clear filters
                  </Button>
                {/snippet}
              </EmptyState>
            {:else}
              <EmptyState
                kind="first-use"
                title="No uploads yet"
                description="Every image you upload lands here, with links ready to share and full control over visibility."
              >
                {#snippet preview()}
                  <GhostPreview mode={settings.history.viewMode} />
                {/snippet}
                {#snippet action()}
                  <Button
                    variant="primary"
                    size="md"
                    rounded="lg"
                    href="/upload"
                  >
                    <Icon icon="ph:upload-simple" class="h-4 w-4" />
                    Upload an image
                  </Button>
                {/snippet}
              </EmptyState>
            {/if}
          {/snippet}
          {#snippet more()}
            <Feed.More>
              <span>View More</span>
            </Feed.More>
          {/snippet}
        </Feed.Content>
      </Feed.Layout>
    </div>
  </section>

  {#if selection.count > 0 && !feed.replacing}
    <SelectionActionBar
      selectedCount={selection.count}
      totalCount={feed.items.length}
      onSelectAll={() => selection.all(feed.items.map((item) => item.id))}
      onDeselectAll={() => selection.clear()}
      onCancel={() => selection.exit()}
    >
      {#snippet actions()}
        <Actions.Visibility />
        <Actions.Collection />
        <Actions.Tag />
        <Actions.Download />
        <div class="h-6 w-px bg-border"></div>
        <Actions.Delete />
      {/snippet}
    </SelectionActionBar>
  {/if}
</Feed.Root>
