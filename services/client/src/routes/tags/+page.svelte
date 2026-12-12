<script lang="ts">
  import {
    EmptyState,
    GhostChips,
    PageHeader,
    ViewModeToggle,
  } from '@slink/feature/Layout';
  import { CreateTagDialog, TagTreeView } from '@slink/feature/Tag';
  import { TagsSkeleton } from '@slink/feature/Tag';
  import { createTagColumns } from '@slink/feature/Tag/TagDataTable/columns.svelte';
  import * as Feed from '@slink/feeds/core';
  import { Button } from '@slink/ui/components/button';
  import { DataTable } from '@slink/ui/components/data-table';
  import { EnhancedInput } from '@slink/ui/components/input';
  import { SplitButton } from '@slink/ui/components/split-button';

  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { Tag, TagOrderBy } from '@slink/api/Resources/TagResource';

  import { supportedViewModes } from '@slink/lib/settings';
  import { Tags } from '@slink/lib/state/feed/tags.svelte';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();

  const settings = $derived(data.settings);

  let creating = $state(false);

  const mode = $derived(settings.tags.viewMode);

  function handleCreateTag() {
    creating = true;
  }

  const tags = new Tags(data);
  const actions = {
    onDelete: (tag: Tag) => tags.deleteTag(tag.id),
    onMove: (id: string, parent: string | null) => tags.moveTag(id, parent),
  };
  const tagColumns = createTagColumns(actions);
</script>

<svelte:head>
  <title>My Tags | Slink</title>
</svelte:head>

{#snippet searchToolbar()}
  <div class="lg:max-w-sm">
    <EnhancedInput
      bind:value={tags.search}
      placeholder="Search tags..."
      size="md"
    >
      {#snippet leftIcon()}
        <Icon icon="lucide:search" class="h-4 w-4" />
      {/snippet}
    </EnhancedInput>
  </div>
{/snippet}

{#snippet emptyState()}
  {#if tags.searching}
    <EmptyState
      kind="no-results"
      icon="ph:magnifying-glass"
      title="No tags found"
      description="Try a different search term."
    />
  {:else}
    <EmptyState
      kind="first-use"
      title="No tags yet"
      description="Label your images with tags to filter and find them fast."
    >
      {#snippet preview()}
        <GhostChips />
      {/snippet}
      {#snippet action()}
        <Button
          variant="primary"
          size="md"
          rounded="lg"
          onclick={handleCreateTag}
        >
          <Icon icon="lucide:plus" class="h-4 w-4" />
          New tag
        </Button>
      {/snippet}
    </EmptyState>
  {/if}
{/snippet}

<Feed.Root feed={tags.feed}>
  <section in:fade={{ duration: 300 }}>
    <div class="flex flex-col px-4 py-6 sm:px-6 w-full">
      <div in:fade={{ duration: 400, delay: 100 }}>
        <PageHeader>
          {#snippet title()}My Tags{/snippet}
          {#snippet subtitle()}Create and organize tags for your images{/snippet}
          {#snippet actions()}
            <ViewModeToggle
              value={mode}
              modes={supportedViewModes.tags}
              on={{
                change: (newMode) => {
                  settings.tags.viewMode = newMode;
                  tags.setViewMode(newMode);
                },
              }}
            />
            <SplitButton onclick={handleCreateTag}>
              Create
              {#snippet aside()}
                <Icon icon="lucide:plus" class="w-3.5 h-3.5" />
              {/snippet}
            </SplitButton>
          {/snippet}
        </PageHeader>
      </div>

      <Feed.Layout {mode}>
        <Feed.Table
          is="table"
          columns={tagColumns}
          sorting={[]}
          onSort={(orderBy, order) =>
            tags.setSorting(orderBy as TagOrderBy | null, order)}
        >
          {#snippet children(tagsTable)}
            <DataTable table={tagsTable} isLoading={tags.feed.status.loading} />
          {/snippet}
        </Feed.Table>
        <Feed.Mode is="tree" pageSize={false}>
          <TagTreeView {tags} {...actions} />
        </Feed.Mode>
        <Feed.Toolbar sizes={[10, 20, 50, 100]}>
          {@render searchToolbar()}
        </Feed.Toolbar>
        <Feed.Content>
          {#snippet loading(currentMode)}
            <TagsSkeleton
              count={10}
              variant={currentMode === 'tree' ? 'tree' : 'table'}
            />
          {/snippet}
          {#snippet empty()}
            {@render emptyState()}
          {/snippet}
          {#snippet more()}
            {#if tags.searching}
              <Feed.More />
            {/if}
          {/snippet}
        </Feed.Content>
      </Feed.Layout>
    </div>
  </section>

  <CreateTagDialog bind:open={creating} onCreated={() => tags.refetch()} />
</Feed.Root>
