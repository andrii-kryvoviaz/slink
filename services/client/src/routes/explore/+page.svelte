<script lang="ts">
  import {
    ExploreGridView,
    ExploreListView,
    PostViewer,
  } from '@slink/feature/Image';
  import {
    EmptyState,
    ExploreSkeleton,
    GhostPreview,
    ViewModeToggle,
  } from '@slink/feature/Layout';
  import { SearchBar } from '@slink/feature/Search';
  import * as Feed from '@slink/feeds/core';
  import { Button } from '@slink/ui/components/button';
  import { watch } from 'runed';

  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import { isAdmin } from '@slink/lib/auth/utils';
  import { supportedViewModes } from '@slink/lib/settings';
  import * as listings from '@slink/lib/state/feed/listings';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();

  const settings = $derived(data.settings);

  const userIsAdmin = $derived(isAdmin(data.user));
  const licensingEnabled = $derived(
    data.globalSettings?.image?.enableLicensing ?? false,
  );

  const { feed, filter } = listings.explore.open(data);
  const clear = () => filter.set({});

  watch(
    () => filter.current,
    (next) => {
      if (!next.searchTerm) void clear();
    },
  );
</script>

<svelte:head>
  <title>Explore Gallery | Slink</title>
</svelte:head>

<Feed.Viewer {feed} media={(image) => image}>
  <main in:fade={{ duration: 500 }} class="min-h-full">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8 py-8">
      <div class="mb-8 flex items-center gap-3">
        <h1 class="sr-only">Explore</h1>
        <SearchBar
          searchTerm={filter.current.searchTerm}
          searchBy={filter.current.searchBy}
          onsearch={(next) => filter.set(next)}
          onclear={clear}
        />
        <ViewModeToggle
          value={settings.explore.viewMode}
          modes={supportedViewModes.explore}
          size="xl"
          labelMode="active"
          on={{
            change: (mode) => {
              settings.explore.viewMode = mode;
            },
          }}
        />
      </div>

      <Feed.Layout mode={settings.explore.viewMode}>
        <Feed.Mode is="grid">
          <ExploreGridView
            items={feed.items}
            {licensingEnabled}
            {userIsAdmin}
          />
        </Feed.Mode>
        <Feed.Mode is="list">
          <ExploreListView
            items={feed.items}
            {licensingEnabled}
            {userIsAdmin}
          />
        </Feed.Mode>
        <Feed.Content>
          {#snippet loading(mode)}
            <div in:fade={{ duration: 200 }}>
              <ExploreSkeleton count={12} viewMode={mode} />
            </div>
          {/snippet}
          {#snippet empty()}
            <div in:fade={{ duration: 200 }}>
              {#if !filter.current.searchTerm}
                <EmptyState
                  kind="first-use"
                  title="Nothing shared yet"
                  description="Public images from everyone on this instance show up here. Yours could be first."
                >
                  {#snippet preview()}
                    <GhostPreview mode={settings.explore.viewMode} />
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
                  {#snippet hint()}
                    Uploads are private until you make them public
                  {/snippet}
                </EmptyState>
              {:else}
                <EmptyState
                  kind="no-results"
                  icon="ph:magnifying-glass"
                  title="No images found"
                  description={`Nothing matches "${filter.current.searchTerm}". Try a different search term.`}
                >
                  {#snippet action()}
                    <Button
                      variant="outline"
                      size="sm"
                      rounded="lg"
                      onclick={clear}
                    >
                      Clear search
                    </Button>
                  {/snippet}
                </EmptyState>
              {/if}
            </div>
          {/snippet}
        </Feed.Content>
      </Feed.Layout>
    </div>
  </main>

  <PostViewer />
</Feed.Viewer>
