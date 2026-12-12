<script lang="ts">
  import {
    CollectionActionsDropdown,
    CollectionGridView,
    CreateCollectionDialog,
    columns,
  } from '@slink/feature/Collection';
  import {
    CollectionSkeleton,
    EmptyState,
    GhostFolders,
    PageHeader,
    ViewModeToggle,
  } from '@slink/feature/Layout';
  import * as Feed from '@slink/feeds/core';
  import { Button } from '@slink/ui/components/button';
  import { DataTable } from '@slink/ui/components/data-table';
  import { EnhancedInput } from '@slink/ui/components/input';
  import { SplitButton } from '@slink/ui/components/split-button';

  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { CollectionResponse } from '@slink/api/Response';

  import { supportedViewModes } from '@slink/lib/settings';
  import * as listings from '@slink/lib/state/feed/listings';

  import { Search } from '@slink/utils/navigation/search.svelte';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();
  const settings = $derived(data.settings);
  let creating = $state(false);

  const search = new Search(data.term);
  const { feed } = listings.collections.open(data, {
    filter: () => search.settled,
  });
</script>

<svelte:head>
  <title>Collections | Slink</title>
</svelte:head>

{#snippet menu(collection: CollectionResponse)}
  <div class="flex items-center justify-end">
    <CollectionActionsDropdown {collection} />
  </div>
{/snippet}

<Feed.Root {feed}>
  <main in:fade={{ duration: 500 }} class="min-h-full">
    <div class="flex flex-col px-4 py-6 sm:px-6 w-full">
      <div in:fade={{ duration: 400, delay: 100 }}>
        <PageHeader>
          {#snippet title()}Collections{/snippet}
          {#snippet subtitle()}Organize your images into albums{/snippet}
          {#snippet actions()}
            <ViewModeToggle
              value={settings.collections.viewMode}
              modes={supportedViewModes.collections}
              on={{
                change: (mode) => {
                  settings.collections.viewMode = mode;
                },
              }}
            />
            <SplitButton onclick={() => (creating = true)}>
              Create
              {#snippet aside()}
                <Icon icon="lucide:plus" class="w-3.5 h-3.5" />
              {/snippet}
            </SplitButton>
          {/snippet}
        </PageHeader>
      </div>

      <Feed.Layout mode={settings.collections.viewMode}>
        <Feed.Mode is="grid">
          <CollectionGridView items={feed.items} actions={menu} />
        </Feed.Mode>
        <Feed.Table is="table" columns={columns(menu)}>
          {#snippet children(collectionsTable)}
            <DataTable
              table={collectionsTable}
              isLoading={feed.status.loading}
            />
          {/snippet}
        </Feed.Table>
        <Feed.Toolbar>
          <div class="lg:max-w-sm">
            <EnhancedInput
              bind:value={search.current}
              placeholder="Search collections..."
              size="md"
            >
              {#snippet leftIcon()}
                <Icon icon="lucide:search" class="h-4 w-4" />
              {/snippet}
            </EnhancedInput>
          </div>
        </Feed.Toolbar>
        <Feed.Content>
          {#snippet loading(mode)}
            <CollectionSkeleton count={12} viewMode={mode} />
          {/snippet}
          {#snippet empty()}
            {#if search.current}
              <EmptyState
                kind="no-results"
                icon="ph:magnifying-glass"
                title="No collections found"
                description="Try a different search term."
              />
            {:else}
              <EmptyState
                kind="first-use"
                title="No collections yet"
                description="Group related images and share them as one link."
              >
                {#snippet preview()}
                  <GhostFolders />
                {/snippet}
                {#snippet action()}
                  <Button
                    variant="primary"
                    size="md"
                    rounded="lg"
                    onclick={() => (creating = true)}
                  >
                    <Icon icon="lucide:plus" class="h-4 w-4" />
                    New collection
                  </Button>
                {/snippet}
              </EmptyState>
            {/if}
          {/snippet}
        </Feed.Content>
      </Feed.Layout>
    </div>
  </main>

  <CreateCollectionDialog
    bind:open={creating}
    onCreated={() => feed.restart()}
  />
</Feed.Root>
