<script lang="ts">
  import { ApiClient } from '@slink/api';
  import {
    CollectionPickerList,
    CreateCollectionDialog,
  } from '@slink/feature/Collection';
  import {
    Batch,
    BatchPickerAction,
    DeleteAction,
    DownloadAction,
    HistoryGridView,
    HistoryListView,
    SelectionActionBar,
    VisibilityAction,
    createBatchCollectionPickerState,
    createBatchTagPickerState,
  } from '@slink/feature/Image';
  import { createHistoryColumns } from '@slink/feature/Image/History/HistoryDataTable/columns.svelte';
  import {
    EmptyState,
    GhostPreview,
    HistorySkeleton,
    PageHeader,
    ViewModeToggle,
  } from '@slink/feature/Layout';
  import {
    CreateTagDialog,
    TagFilter,
    TagMatchModeToggle,
    TagPickerList,
  } from '@slink/feature/Tag';
  import * as Feed from '@slink/feeds/core';
  import { Button } from '@slink/ui/components/button';
  import { DataTable } from '@slink/ui/components/data-table';
  import { FilterSummary } from '@slink/ui/components/filter';

  import { plural } from '#lib/utils/i18n/index.js';
  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { supportedViewModes } from '@slink/lib/settings';
  import { Resource } from '@slink/lib/state/core/resource.svelte';
  import { images } from '@slink/lib/state/entity';
  import * as listings from '@slink/lib/state/feed/listings';

  import { graceful } from '@slink/utils/async/graceful';
  import { same } from '@slink/utils/object/same';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();

  const settings = $derived(data.settings);
  const { feed, filter, selection } = listings.history.open(data);
  const batch = new Batch(selection, images());
  const collectionPicker = createBatchCollectionPickerState(batch);
  const tagPicker = createBatchTagPickerState(batch);
  const columns = createHistoryColumns(selection, () => feed.items);

  let picked = data.selectedTags;
  const tags = new Resource(
    () => filter.current.tagIds,
    (_signal, ids) => {
      const known = picked.map((tag) => tag.id);
      if (same(ids, known)) return Promise.resolve(picked);
      return graceful(() => ApiClient.tag.getByIds(ids), []);
    },
    data.selectedTags,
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
        <VisibilityAction
          selectedCount={selection.count}
          loading={batch.isLoading}
          onAction={batch.updateVisibility}
        />
        <BatchPickerAction
          icon="lucide:folder"
          label="Collection"
          confirmLabel="Add to Collection"
          selectedCount={selection.count}
          loading={batch.isLoading}
          state={collectionPicker}
        >
          {#snippet children(collections, list)}
            <CollectionPickerList {collections} {...list} />
          {/snippet}
        </BatchPickerAction>
        <BatchPickerAction
          icon="lucide:tag"
          label="Tag"
          confirmLabel="Assign Tags"
          selectedCount={selection.count}
          loading={batch.isLoading}
          state={tagPicker}
        >
          {#snippet children(tags, list)}
            <TagPickerList {tags} {...list} />
          {/snippet}
        </BatchPickerAction>
        <DownloadAction loading={batch.isLoading} onAction={batch.download} />
        <div class="h-6 w-px bg-border"></div>
        <DeleteAction
          selectedCount={selection.count}
          loading={batch.isLoading}
          onAction={batch.delete}
        />
      {/snippet}
    </SelectionActionBar>
  {/if}

  <CreateCollectionDialog
    bind:open={collectionPicker.creating}
    onCreated={(item) => collectionPicker.picker.addItem(item)}
    onClose={collectionPicker.resume}
  />
  <CreateTagDialog
    bind:open={tagPicker.creating}
    onCreated={(item) => tagPicker.picker.addItem(item)}
    onClose={tagPicker.resume}
  />
</Feed.Root>
