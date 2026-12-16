<script lang="ts">
  import {
    CollectionDownloadButton,
    CollectionItemDropdown,
    CollectionViewPreferences,
  } from '@slink/feature/Collection';
  import {
    CardActionsOverlay,
    DimensionsBadge,
    ImagePlaceholder,
    LicenseInfo,
    PostViewer,
    ViewCountBadge,
  } from '@slink/feature/Image';
  import {
    imageCardVariants,
    interactive,
  } from '@slink/feature/Image/ImageView.theme';
  import MediaTrigger from '@slink/feature/Image/Trigger.svelte';
  import { EmptyState, GhostGrid, Masonry } from '@slink/feature/Layout';
  import { ExploreSkeleton } from '@slink/feature/Layout';
  import * as Share from '@slink/feature/Share';
  import { createShare } from '@slink/feature/Share/State/State.svelte';
  import {
    EditableText,
    ExpandableText,
    FormattedDate,
  } from '@slink/feature/Text';
  import { UserAvatar } from '@slink/feature/User';
  import * as Feed from '@slink/feeds/core';
  import { BackLink } from '@slink/ui/components/back-link';
  import { Button } from '@slink/ui/components/button';

  import Icon from '@iconify/svelte';
  import { fade, fly } from 'svelte/transition';

  import { intersect } from '@slink/lib/actions/intersect';
  import { use } from '@slink/lib/state';
  import { Collections } from '@slink/lib/state/entity';
  import { Collection } from '@slink/lib/state/feed/collection.svelte';
  import * as listings from '@slink/lib/state/feed/listings';

  import { PreviewUrl, routes } from '@slink/utils/url';

  import type { PageProps } from './$types';
  import Title from './Title.svelte';

  let { data }: { data: PageProps['data'] } = $props();

  const settings = $derived(data.settings);

  const { feed } = listings.collection.open(
    { listing: data.collection ? data.listing : null },
    { filter: () => data.collectionId },
  );
  const state = new Collection(data, feed);
  const collection = $derived(state.current);
  const isOwner = $derived(
    data.user !== null &&
      collection !== null &&
      collection.userId === data.user?.id,
  );
  const hasMedia = $derived((collection?.itemCount ?? 0) > 0);

  const collections = use(Collections);
  const share = createShare({
    fetchShare: () => collections.share(data.collectionId),
    onUnpublished: () => state.clearSharing(),
    initial: data.collection?.sharing ?? null,
  });

  const licensingEnabled = $derived(
    data.globalSettings?.image?.enableLicensing ?? false,
  );

  const shareIntro = Share.controls.intro();
</script>

<Feed.Viewer {feed} media={(row) => row.item} unavailable={state.unavailable}>
  {#if state.unavailable}
    <Title />
    <main class="min-h-full">
      <div class="container mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <EmptyState
          kind="no-results"
          tone="danger"
          icon="ph:folder-notch-open-duotone"
          title="Collection not found"
          description="This collection doesn't exist or you don't have permission to view it."
        />
      </div>
    </main>
  {:else}
    <Title name={collection?.name} />
    <main in:fade={{ duration: 500 }} class="min-h-full">
      <div class="container mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="mb-8">
          {#if isOwner}
            <BackLink href="/collections" class="mb-4">
              Back to Collections
            </BackLink>
          {/if}

          {#if collection}
            <div
              class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
              <div class="min-w-0 flex-1">
                <div class="flex items-center gap-3">
                  <div
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-muted"
                  >
                    <Icon
                      icon="ph:folder-simple-duotone"
                      class="h-5 w-5 text-foreground-muted"
                    />
                  </div>
                  <div class="min-w-0 flex-1">
                    {#if isOwner}
                      <EditableText
                        value={collection.name}
                        type="input"
                        placeholder="Collection name..."
                        emptyText="Add a name..."
                        isLoading={state.saving.name}
                        showActions={false}
                        class="[&_button]:py-1 [&_button]:px-2 [&_button]:-mx-2 [&_input]:py-1 [&_input]:px-2 [&_input]:text-lg [&_input]:font-semibold [&_span]:text-lg [&_span]:font-semibold [&_span]:text-foreground"
                        on={{ change: (name) => state.save('name', name) }}
                      />
                    {:else}
                      <h1
                        class="text-lg font-semibold text-foreground truncate"
                      >
                        {collection.name}
                      </h1>
                    {/if}
                    <div
                      class="flex items-center gap-2 text-sm text-foreground-muted"
                    >
                      {#if !feed.replacing && (feed.items.length > 0 || feed.isEmpty)}
                        <span>{feed.pages.total} items</span>
                        <span class="text-border-strong">·</span>
                      {/if}
                      <FormattedDate date={collection.createdAt.timestamp} />
                    </div>
                  </div>
                </div>
                {#if isOwner}
                  <EditableText
                    value={collection.description ?? ''}
                    type="textarea"
                    placeholder="Add a description..."
                    emptyText="Click to add a description..."
                    isLoading={state.saving.description}
                    class="mt-3 ml-13"
                    on={{
                      change: (description) =>
                        state.save('description', description),
                    }}
                  />
                {:else if collection.description}
                  <p class="text-sm text-foreground-muted mt-3 ml-13">
                    {collection.description}
                  </p>
                {/if}
              </div>
              <div class="shrink-0 h-10 flex items-center gap-2">
                {#if isOwner}
                  <Button
                    variant="glass"
                    size="sm"
                    rounded="full"
                    href={routes.general.uploadToCollection(data.collectionId)}
                    class="flex flex-row gap-2"
                  >
                    <Icon icon="ph:plus" class="h-4 w-4" />
                    Add images
                  </Button>
                  <Share.Provider state={share}>
                    <Share.Popover
                      width="w-80 p-3"
                      triggerLabel="Share collection"
                      introActive={!share.isInitialized}
                      onUnpublish={() => share.unpublish()}
                    >
                      {#snippet trigger()}
                        <Button
                          variant="glass"
                          size="sm"
                          rounded="full"
                          justify="center"
                          class="flex flex-row gap-2"
                          title={share.isInitialized
                            ? 'Manage share link'
                            : 'Share this collection'}
                        >
                          {#snippet leftIcon()}
                            {#if share.isInitialized}
                              <Icon
                                icon="fluent:link-settings-24-regular"
                                class="h-4 w-4"
                              />
                            {:else}
                              <Icon
                                icon="fluent:link-multiple-20-regular"
                                class="h-4 w-4"
                              />
                            {/if}
                          {/snippet}
                          {share.isInitialized ? 'Manage' : 'Share'}
                        </Button>
                      {/snippet}

                      {#snippet intro()}
                        <div class={shareIntro.wrap()}>
                          <Share.AccentIcon size="lg">
                            <Icon icon="ph:link-simple-fill" class="h-5 w-5" />
                          </Share.AccentIcon>
                          <h3 class={shareIntro.title()}>
                            Share this collection
                          </h3>
                          <p class={shareIntro.description()}>
                            Create a public link. Anyone with the link will be
                            able to view this collection.
                          </p>
                          <div class={shareIntro.actions()}>
                            <Button
                              variant="outline-blue"
                              rounded="full"
                              size="sm"
                              class="w-full font-medium"
                              loading={share.isLoading}
                              onclick={share.load}
                            >
                              Create share link
                            </Button>
                          </div>
                        </div>
                      {/snippet}
                    </Share.Popover>
                  </Share.Provider>
                {/if}
                {#if hasMedia}
                  <CollectionDownloadButton collectionId={data.collectionId} />
                {/if}
                <CollectionViewPreferences
                  value={settings.collections}
                  onChange={(next) => {
                    settings.collections = next;
                  }}
                />
              </div>
            </div>
          {/if}
        </div>

        <Feed.Content>
          {#snippet more()}
            {#if settings.collections.loadStrategy === 'infinite_scroll'}
              <div
                class="flex justify-center mt-12 h-10"
                {@attach feed.ready && feed.more
                  ? intersect(feed.next)
                  : undefined}
              >
                {#if feed.status.loading}
                  <div
                    class="flex items-center gap-2 text-sm text-foreground-muted"
                  >
                    <Icon icon="ph:circle-notch" class="h-4 w-4 animate-spin" />
                    <span>Loading more</span>
                  </div>
                {/if}
              </div>
            {:else}
              <Feed.More class="mt-12" />
            {/if}
          {/snippet}
          {#snippet loading()}
            <div in:fade={{ duration: 200 }}>
              <ExploreSkeleton count={12} />
            </div>
          {/snippet}
          {#snippet failure()}
            {@const title = collection
              ? 'Could not load items'
              : 'Could not load collection'}
            <div in:fade={{ duration: 200 }}>
              <EmptyState
                kind="no-results"
                tone="danger"
                icon="ph:folder-notch-open-duotone"
                {title}
              >
                {#snippet action()}
                  <Button onclick={feed.retry}>Retry</Button>
                {/snippet}
              </EmptyState>
            </div>
          {/snippet}
          {#snippet empty()}
            <div in:fade={{ duration: 200 }}>
              <EmptyState
                kind="first-use"
                title="No items yet"
                description={isOwner
                  ? 'Add images to fill this collection.'
                  : 'No items in this collection yet.'}
              >
                {#snippet preview()}
                  <GhostGrid />
                {/snippet}
                {#snippet action()}
                  {#if isOwner}
                    <Button
                      variant="primary"
                      size="md"
                      rounded="lg"
                      href={routes.general.uploadToCollection(
                        data.collectionId,
                      )}
                    >
                      <Icon icon="ph:plus" class="h-4 w-4" />
                      Add images
                    </Button>
                  {/if}
                {/snippet}
              </EmptyState>
            </div>
          {/snippet}
          <div class="contents" inert={feed.replacing}>
            <Masonry items={feed.items}>
              {#snippet itemTemplate(item)}
                {#if item.item}
                  {@const image = item.item}
                  <div
                    in:fly={{
                      y: 20,
                      duration: 300,
                      delay: Math.random() * 100,
                    }}
                    class={imageCardVariants({
                      border: 'token',
                      class: interactive,
                    })}
                    data-slot="media-card"
                  >
                    <MediaTrigger {image} />
                    <div class="relative">
                      <ImagePlaceholder
                        src={item.url ??
                          PreviewUrl.image(image.attributes.fileName, {
                            width: 400,
                            format: 'webp',
                          })}
                        alt={image.attributes.alt}
                        metadata={image.metadata}
                        showMetadata={false}
                        showOpenInNewTab={false}
                        rounded={false}
                      />

                      <div
                        class="absolute inset-0 bg-linear-to-t from-scrim/60 via-scrim/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-200"
                      ></div>

                      <div
                        class="absolute inset-0 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity duration-200 pointer-events-none"
                      >
                        <div
                          class="w-14 h-14 rounded-full bg-scrim/50 flex items-center justify-center"
                        >
                          <Icon
                            icon="ph:arrows-out"
                            class="w-7 h-7 text-on-surface-inverse"
                          />
                        </div>
                      </div>

                      <div
                        class="absolute bottom-2 left-2 flex items-center gap-1.5"
                      >
                        <ViewCountBadge
                          count={image.attributes.views}
                          variant="overlay"
                        />
                        <DimensionsBadge
                          width={image.metadata.width}
                          height={image.metadata.height}
                          variant="overlay"
                        />
                      </div>

                      {#if !isOwner && licensingEnabled && image.license}
                        <div class="absolute bottom-2 right-2 z-20">
                          <LicenseInfo
                            license={image.license}
                            variant="overlay"
                            size="sm"
                          />
                        </div>
                      {/if}

                      <CardActionsOverlay
                        image={{
                          id: image.id,
                          fileName: image.attributes.fileName,
                          url:
                            item.url ?? `/image/${image.attributes.fileName}`,
                          ownerId: image.owner.id,
                        }}
                      />
                    </div>

                    <div class="p-3">
                      <div class="flex items-center gap-2.5">
                        <UserAvatar size="sm" user={image.owner} />
                        <div class="flex-1 min-w-0">
                          <p
                            class="font-medium text-foreground text-sm leading-tight truncate"
                          >
                            {image.owner.displayName}
                          </p>
                          <div class="text-xs text-foreground-muted mt-0.5">
                            <FormattedDate
                              date={image.attributes.createdAt.timestamp}
                            />
                          </div>
                        </div>
                        {#if isOwner}
                          <div class="relative z-20">
                            <CollectionItemDropdown
                              loading={state.removing.has(item.itemId)}
                              onRemove={() => state.remove(item.itemId)}
                            />
                          </div>
                        {/if}
                      </div>

                      {#if image.attributes.description?.trim()}
                        <div
                          class="relative z-20 mt-3 text-sm text-foreground-muted leading-relaxed"
                        >
                          <ExpandableText
                            maxLines={2}
                            text={image.attributes.description}
                          />
                        </div>
                      {/if}
                    </div>
                  </div>
                {/if}
              {/snippet}
            </Masonry>
          </div>
        </Feed.Content>
      </div>
    </main>

    <PostViewer />
  {/if}
</Feed.Viewer>
