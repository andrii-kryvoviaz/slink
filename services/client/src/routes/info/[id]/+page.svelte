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
    ImageSizePicker,
    ImageTagAction,
    ImageVisibilityAction,
    ShareCapsule,
    ViewCountBadge,
    VisibilityBadge,
  } from '@slink/feature/Image';
  import { getCssFilter } from '@slink/feature/Image';
  import { LicenseCard } from '@slink/feature/Image';
  import { Title } from '@slink/feature/Layout';
  import { Tile } from '@slink/feature/Resource';
  import Caption from '@slink/feature/Resource/Image/Caption.svelte';
  import { ImageTagList } from '@slink/feature/Tag';

  import { goto } from '$app/navigation';
  import { fly } from 'svelte/transition';

  import { use } from '@slink/lib/state';
  import { watch } from '@slink/lib/state/core/watch.svelte';

  import { cn } from '@slink/utils/ui';

  import type { PageProps } from './$types';
  import { ImageInfoPageState } from './ImageInfoPageState.svelte';
  import Links from './Links.svelte';

  let { data }: PageProps = $props();

  const state = use(ImageInfoPageState, {
    getData: () => data,
  });

  watch(
    () => state.removed,
    (removed) => {
      if (removed) void goto('/history');
    },
    { lazy: true },
  );
</script>

<Title name="Image Details" />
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
        <Tile
          item={state.image}
          src={state.displayPreview}
          fetchpriority="high"
          class="rounded-md border"
        >
          <Caption media={state.image.media} />
        </Tile>
        <div
          class="absolute top-4 left-4 flex items-center gap-2 opacity-0 group-hover:opacity-100 transition-opacity duration-200"
        >
          <VisibilityBadge isPublic={state.image.isPublic} variant="overlay" />
          <ViewCountBadge count={state.image.views} variant="overlay" />
        </div>
      </div>
      <div class="mt-4">
        <ImageActions image={state.image} layout="hero">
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
      {#if state.image.tags?.length || state.image.collections?.length}
        <div class="mt-4 flex flex-col gap-2">
          {#if state.image.tags?.length}
            <ImageTagList
              variant="neon"
              showImageCount={false}
              removable={false}
              tags={state.image.tags}
              maxVisible={4}
              disableHover={true}
            />
          {/if}
          {#if state.image.collections?.length}
            <ImageCollectionList
              collections={state.image.collections}
              maxVisible={4}
            />
          {/if}
        </div>
      {/if}
    </div>

    <div class="grow lg:basis-md lg:shrink-0 max-w-md min-w-0 space-y-8">
      {#if state.image.bookmarkCount > 0}
        {#key state.image.id}
          <BookmarkersPanel
            imageId={state.image.id}
            count={state.image.bookmarkCount}
          />
        {/key}
      {/if}

      <ImageDescription
        description={state.image.description ?? ''}
        isLoading={state.descriptionIsLoading}
        on={{ change: state.handleSaveDescription }}
      />

      <ImageAltText
        alt={state.image.media.alt}
        isLoading={state.altIsLoading}
        on={{ change: state.handleSaveAlt }}
      />

      <LicenseCard
        imageId={state.image.id}
        license={state.image.media.license?.id}
        licenses={data.licenses ?? []}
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
            width={state.image.media.width}
            height={state.image.media.height}
            on={{ change: state.handleImageSizeChange }}
          />
        </div>
      {/if}

      {#key state.image.id}
        <Links {state} />
      {/key}
    </div>
  </div>
</main>
