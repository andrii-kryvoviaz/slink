<script lang="ts">
  import { CollectionChips } from '@slink/feature/Collection';
  import { ImageSizePicker, getCssFilter } from '@slink/feature/Image';
  import { Title } from '@slink/feature/Layout';
  import {
    Actions,
    BookmarkersPanel,
    Details,
    ViewCountBadge,
    VisibilityBadge,
  } from '@slink/feature/Media';
  import { view } from '@slink/feature/Resource';
  import { TagChips } from '@slink/feature/Tag';
  import * as Control from '@slink/ui/components/control';

  import { goto } from '$app/navigation';
  import { fly } from 'svelte/transition';

  import { use } from '@slink/lib/state';
  import { watch } from '@slink/lib/state/core/watch.svelte';

  import { cn } from '@slink/utils/ui';

  import type { PageProps } from './$types';
  import { InfoState } from './InfoState.svelte';
  import Links from './Links.svelte';

  let { data }: PageProps = $props();

  const state = use(InfoState, {
    getData: () => data,
  });

  const { Hero } = $derived(view(state.item));

  watch(
    () => state.removed,
    (removed) => {
      if (removed) void goto('/history');
    },
    { lazy: true },
  );
</script>

<Title name="Media Details" />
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
      <Hero item={state.item}>
        {#snippet frame(content)}
          <div
            class="relative transition-[filter] duration-300"
            style:filter={getCssFilter(state.selectedFilter)}
          >
            {@render content()}
            <div
              class="absolute top-4 left-4 flex items-center gap-2 opacity-0 group-hover:opacity-100 transition-opacity duration-200"
            >
              <VisibilityBadge
                isPublic={state.item.isPublic}
                variant="overlay"
              />
              <ViewCountBadge count={state.item.views} variant="overlay" />
            </div>
          </div>
        {/snippet}
      </Hero>
      <div class="mt-4">
        <Actions.Root item={state.item}>
          <Control.Hero label="Media actions">
            <Control.Group>
              <Actions.Download />
            </Control.Group>
            <div class="flex items-center gap-1">
              <Actions.Collection />
              <Actions.Tag />
              <Actions.Visibility />
              <div class="w-px h-[18px] bg-border mx-0.5"></div>
              <Actions.Delete />
            </div>
          </Control.Hero>
        </Actions.Root>
      </div>
      {#if state.item.tags?.length || state.item.collections?.length}
        <div class="mt-4 flex flex-col gap-2">
          {#if state.item.tags?.length}
            <TagChips
              variant="neon"
              showCount={false}
              removable={false}
              tags={state.item.tags}
              maxVisible={4}
              disableHover={true}
            />
          {/if}
          {#if state.item.collections?.length}
            <CollectionChips
              collections={state.item.collections}
              maxVisible={4}
            />
          {/if}
        </div>
      {/if}
    </div>

    <div class="grow lg:basis-md lg:shrink-0 max-w-md min-w-0 space-y-8">
      {#if state.item.bookmarkCount > 0}
        {#key state.item.id}
          <BookmarkersPanel
            id={state.item.id}
            count={state.item.bookmarkCount}
          />
        {/key}
      {/if}

      <Details.Description item={state.item} />

      <Details.AltText item={state.item} />

      <Details.License item={state.item} licenses={data.licenses ?? []} />

      {#if state.item.supportsResize}
        <div>
          <div class="flex items-center gap-2 mb-4">
            <h2 class="text-lg font-semibold text-foreground">Resize</h2>
          </div>
          <p class="text-xs text-foreground-muted mb-4">
            Adjust dimensions for the shared link
          </p>
          <ImageSizePicker
            width={state.item.media.width}
            height={state.item.media.height}
            on={{ change: state.resize }}
          />
        </div>
      {/if}

      {#key state.item.id}
        <Links {state} />
      {/key}
    </div>
  </div>
</main>
