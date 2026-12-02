<script lang="ts">
  import { ImageCollectionList } from '@slink/feature/Collection';
  import {
    BookmarkersPanel,
    DownloadZoneAction,
    ImageActions,
    ImageAltText,
    ImageCollectionAction,
    ImageDeleteAction,
    ImageDescription,
    ImagePlaceholder,
    ImageSharesPanel,
    ImageSizePicker,
    ImageTagAction,
    ImageVisibilityAction,
    ShareCapsule,
    ViewCountBadge,
    VisibilityBadge,
  } from '@slink/feature/Image';
  import { getCssFilter } from '@slink/feature/Image';
  import { LicenseCard } from '@slink/feature/Image';
  import { Card as ShareCard } from '@slink/feature/Image';
  import {
    ShareStateRegistry,
    provideShareStateRegistry,
  } from '@slink/feature/Share';
  import { ImageTagList } from '@slink/feature/Tag';
  import { onMount } from 'svelte';

  import { fly } from 'svelte/transition';

  import { SharesFeed } from '@slink/lib/state/SharesFeed.svelte';

  import { cn } from '@slink/utils/ui';

  import type { PageData } from './$types';
  import { createImageInfoPageState } from './ImageInfoPageState.svelte';

  interface Props {
    data: PageData;
  }

  let { data }: Props = $props();

  const state = createImageInfoPageState({
    getData: () => data,
  });

  const sharesFeed = new SharesFeed();

  provideShareStateRegistry(new ShareStateRegistry());

  sharesFeed.setScope({
    shareableId: state.image.id,
    shareableType: 'image',
  });

  onMount(() => {
    void sharesFeed.load({ limit: 100 });
  });

  const handleSharePublished = async (): Promise<void> => {
    await sharesFeed.reload({ limit: 100 });
  };
</script>

<svelte:head>
  <title>Image Details | Slink</title>
</svelte:head>

<main
  in:fly={{ y: 20, duration: 400, delay: 100 }}
  class="container mx-auto px-4 sm:px-6 lg:px-8 py-8"
>
  <div class="flex flex-col lg:flex-row gap-8">
    <div
      class={cn(
        'w-full min-w-0 relative group',
        'lg:sticky lg:top-8 lg:self-start',
        state.maxWidthClass,
      )}
    >
      <div
        class="relative transition-[filter] duration-300"
        style:filter={getCssFilter(state.selectedFilter)}
      >
        <ImagePlaceholder
          src={state.displayPreview}
          alt={state.image.alt || 'Image preview'}
          fetchpriority="high"
          metadata={state.image}
          showOpenInNewTab={false}
        />
        <div
          class="absolute top-4 left-4 flex items-center gap-2 opacity-0 group-hover:opacity-100 transition-opacity duration-200"
        >
          <VisibilityBadge isPublic={state.image.isPublic} variant="overlay" />
          <ViewCountBadge count={state.image.views} variant="overlay" />
        </div>
      </div>
      <div class="mt-4">
        <ImageActions
          bind:image={state.actionBarImage}
          layout="hero"
          on={{
            tagChange: state.handleTagChange,
            collectionChange: state.handleCollectionChange,
          }}
        >
          <div
            class="flex items-center gap-3"
            role="toolbar"
            aria-label="Image actions"
          >
            <ShareCapsule>
              <DownloadZoneAction />
            </ShareCapsule>
            <div class="flex items-center gap-1">
              <ImageCollectionAction />
              <ImageTagAction />
              <ImageVisibilityAction />
              <div class="w-px h-[18px] bg-border mx-0.5"></div>
              <ImageDeleteAction />
            </div>
          </div>
        </ImageActions>
      </div>
      {#if state.imageTags.length > 0 || state.imageCollections.length > 0}
        <div class="mt-4 flex flex-col gap-2">
          {#if state.imageTags.length > 0}
            <ImageTagList
              imageId={state.image.id}
              variant="neon"
              showImageCount={false}
              removable={false}
              initialTags={state.imageTags}
              maxVisible={4}
              disableHover={true}
            />
          {/if}
          {#if state.imageCollections.length > 0}
            <ImageCollectionList
              collections={state.imageCollections}
              maxVisible={4}
            />
          {/if}
        </div>
      {/if}
    </div>

    <div class="grow lg:basis-md lg:shrink-0 max-w-md min-w-0 space-y-8">
      <BookmarkersPanel
        imageId={state.image.id}
        count={state.image.bookmarkCount}
      />

      <ImageDescription
        description={state.image.description ?? ''}
        isLoading={state.descriptionIsLoading}
        on={{ change: state.handleSaveDescription }}
      />

      <ImageAltText
        alt={state.image.alt ?? ''}
        isLoading={state.altIsLoading}
        on={{ change: state.handleSaveAlt }}
      />

      <LicenseCard
        imageId={state.image.id}
        license={state.image.license}
        licenses={data.licenses ?? []}
        licensingEnabled={data.licensingEnabled ?? false}
        on={{ licenseSaved: state.handleLicenseSaved }}
      />

      {#if state.image.supportsResize}
        <div>
          <div class="flex items-center gap-2 mb-4">
            <h2 class="text-lg font-semibold text-foreground">Resize</h2>
          </div>
          <p class="text-xs text-foreground-muted mb-4">
            Adjust dimensions for the shared link
          </p>
          <ImageSizePicker
            width={state.image.width}
            height={state.image.height}
            on={{ change: state.handleImageSizeChange }}
          />
        </div>
      {/if}

      <ShareCard
        image={state.image}
        filter={state.selectedFilter}
        previewUrl={state.thumbnailPreview}
        onFilterChange={state.image.supportsResize
          ? state.handleFilterChange
          : undefined}
        resizeParams={state.unsignedParams}
        onPublished={handleSharePublished}
      />

      <ImageSharesPanel feed={sharesFeed} />
    </div>
  </div>
</main>
