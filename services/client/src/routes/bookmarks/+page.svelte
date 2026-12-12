<script lang="ts">
  import { ApiClient } from '@slink/api';
  import {
    ExploreGridView,
    ExploreListView,
    PostViewer,
    SavedDateBadge,
  } from '@slink/feature/Image';
  import {
    Card,
    EmptyState,
    ExploreSkeleton,
    GhostPreview,
    PageHeader,
    ViewModeToggle,
    hintIconVariants,
  } from '@slink/feature/Layout';
  import * as Feed from '@slink/feeds/core';
  import { Button } from '@slink/ui/components/button';

  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { BookmarkItem, ImageListingItem } from '@slink/api/Response';

  import { supportedViewModes } from '@slink/lib/settings';
  import { images } from '@slink/lib/state/entity';
  import * as listings from '@slink/lib/state/feed/listings';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  import { toast } from '@slink/utils/ui/toast-sonner.svelte';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();

  const settings = $derived(data.settings);

  const licensingEnabled = $derived(
    data.globalSettings?.image?.enableLicensing ?? false,
  );

  const { feed } = listings.bookmarks.open(data);
  const store = images();
  const items = $derived(feed.items.map(({ image }) => image));
  function media({ image }: BookmarkItem) {
    if ('url' in image) return image;
  }

  async function remove(id: string) {
    if (!feed.has(id)) return;
    try {
      await ApiClient.bookmark.removeBookmark(id);
      store.patch(id, { isBookmarked: false });
    } catch {
      toast.error(messages.bookmark.failedToUpdate);
    }
  }
</script>

<svelte:head>
  <title>Bookmarks | Slink</title>
</svelte:head>

{#snippet savedBadge(image: ImageListingItem)}
  {@const savedAt = feed.get(image.id)?.createdAt.timestamp}
  {#if savedAt}
    <SavedDateBadge date={savedAt} variant="overlay" />
  {/if}
{/snippet}

{#snippet unavailableCard(image: Pick<ImageListingItem, 'id'>)}
  <Card class="break-inside-avoid p-8 text-center">
    <Icon icon="ph:image-broken" class="w-12 h-12 mx-auto text-ring mb-3" />
    <p class="text-foreground-muted text-sm">Image no longer available</p>
    <Button
      variant="outline-danger"
      size="sm"
      rounded="lg"
      class="mt-4"
      onclick={() => remove(image.id)}
    >
      Remove bookmark
    </Button>
  </Card>
{/snippet}

<Feed.Viewer {feed} {media}>
  <main in:fade={{ duration: 500 }} class="min-h-full">
    <div class="flex flex-col px-4 py-6 sm:px-6 w-full">
      <PageHeader>
        {#snippet title()}Bookmarks{/snippet}
        {#snippet subtitle()}Your saved images from the community{/snippet}
        {#snippet actions()}
          <ViewModeToggle
            value={settings.bookmarks.viewMode}
            modes={supportedViewModes.bookmarks}
            on={{
              change: (mode) => {
                settings.bookmarks.viewMode = mode;
              },
            }}
          />
        {/snippet}
      </PageHeader>

      <Feed.Layout mode={settings.bookmarks.viewMode}>
        <Feed.Mode is="grid">
          <ExploreGridView
            {items}
            {licensingEnabled}
            userIsAdmin={false}
            badge={savedBadge}
            unavailable={unavailableCard}
          />
        </Feed.Mode>
        <Feed.Mode is="list">
          <ExploreListView
            {items}
            {licensingEnabled}
            userIsAdmin={false}
            badge={savedBadge}
            unavailable={unavailableCard}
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
              <EmptyState
                kind="first-use"
                title="No bookmarks yet"
                description="Images you bookmark are collected here, ready when you need them."
              >
                {#snippet preview()}
                  <GhostPreview mode={settings.bookmarks.viewMode} />
                {/snippet}
                {#snippet action()}
                  <Button
                    variant="primary"
                    size="md"
                    rounded="lg"
                    href="/explore"
                  >
                    <Icon icon="lucide:search" class="h-4 w-4" />
                    Explore images
                  </Button>
                {/snippet}
                {#snippet hint()}
                  <span class={hintIconVariants()}>
                    <Icon icon="ph:bookmark-simple" class="h-3 w-3" />
                  </span>
                  Tap the bookmark on any image to save it here
                {/snippet}
              </EmptyState>
            </div>
          {/snippet}
        </Feed.Content>
      </Feed.Layout>
    </div>
  </main>

  <PostViewer />
</Feed.Viewer>
