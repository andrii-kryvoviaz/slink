<script lang="ts">
  import { ApiClient } from '@slink/api';
  import { LoadMoreButton } from '@slink/feature/Action';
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
  import { EmptyState, GhostGrid, Masonry } from '@slink/feature/Layout';
  import { ExploreSkeleton } from '@slink/feature/Layout';
  import * as Share from '@slink/feature/Share';
  import {
    EditableText,
    ExpandableText,
    FormattedDate,
  } from '@slink/feature/Text';
  import { UserAvatar } from '@slink/feature/User';
  import { BackLink } from '@slink/ui/components/back-link';
  import { Button } from '@slink/ui/components/button';
  import { untrack } from 'svelte';

  import { page } from '$app/state';
  import Icon from '@iconify/svelte';
  import { fade, fly } from 'svelte/transition';

  import type { CollectionItem, CollectionResponse } from '@slink/api/Response';
  import type { AuthenticatedUser } from '@slink/api/Response/User/AuthenticatedUser';

  import { intersect } from '@slink/lib/actions/intersect';
  import { skeleton } from '@slink/lib/actions/skeleton';
  import type { CollectionsState } from '@slink/lib/settings/UserSettings.svelte';
  import { useCollectionItemsFeed } from '@slink/lib/state/CollectionItemsFeed.svelte';
  import { MediaFeedAdapter } from '@slink/lib/state/MediaFeedAdapter';
  import { usePostViewerState } from '@slink/lib/state/PostViewerState.svelte';

  import { Key } from '@slink/utils/ui';
  import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';
  import { PreviewUrl, routes } from '@slink/utils/url';

  interface Props {
    data: {
      collectionId: string;
      user: AuthenticatedUser | null;
      hasAny: boolean;
      collection: CollectionResponse | null;
      globalSettings?: {
        image?: {
          enableLicensing?: boolean;
        };
      };
    };
  }

  let { data }: Props = $props();

  const { settings } = page.data;

  const licensingEnabled = $derived(
    data.globalSettings?.image?.enableLicensing ?? false,
  );
  const itemsFeed = useCollectionItemsFeed();
  const postViewerState = usePostViewerState();
  itemsFeed.setPageSize(settings.collections.pageSize);
  itemsFeed.setCollectionId(data.collectionId);
  itemsFeed.hydrateCollection(data.collection);
  itemsFeed.hydrate({ hasItems: data.hasAny });

  const handleViewPreferencesChange = async (next: CollectionsState) => {
    settings.collections = next;
    await itemsFeed.applyPageSize(next.pageSize);
  };

  const isOwner = $derived(
    data.user !== null &&
      itemsFeed.collection !== null &&
      itemsFeed.collection.userId === data.user?.id,
  );
  const hasMedia = $derived(
    data.hasAny || (itemsFeed.collection?.itemCount ?? 0) > 0,
  );

  $effect(() => {
    const collectionId = data.collectionId;
    const collection = data.collection;
    const hasAny = data.hasAny;

    untrack(() => {
      itemsFeed.setCollectionId(collectionId);
      itemsFeed.hydrateCollection(collection);
      itemsFeed.hydrate({ hasItems: hasAny });
      if (itemsFeed.needsLoad) {
        itemsFeed.load();
      }
    });
  });

  const feedAdapter = new MediaFeedAdapter(itemsFeed);
  postViewerState.setFeed(feedAdapter, 'collection');

  $effect(() => {
    if (!postViewerState.isOpen && itemsFeed.isDirty) {
      postViewerState.openFromUrlAsync();
    }
  });

  let sharePopoverOpen = $state(false);
  let removingItems: Set<string> = $state(new Set());
  let isSavingName = $state(false);
  let isSavingDescription = $state(false);

  const share = Share.createShare({
    fetchShare: () => ApiClient.collection.share(data.collectionId),
    onUnpublished: () => itemsFeed.clearSharing(),
    initial: data.collection?.sharing ?? null,
  });

  const shareIntro = Share.controls.intro();

  const openPostViewer = (imageId: string) => {
    const index = itemsFeed.getItemIndex(imageId);
    if (index !== -1) {
      postViewerState.open(index);
    }
  };

  const handleRemoveItem = async (item: CollectionItem) => {
    removingItems.add(item.itemId);
    removingItems = new Set(removingItems);
    await itemsFeed.removeItemFromCollection(item.itemId);
    removingItems.delete(item.itemId);
    removingItems = new Set(removingItems);
  };

  const handleUpdateName = async (name: string) => {
    isSavingName = true;
    try {
      await itemsFeed.updateDetails({ name });
    } catch (error: unknown) {
      printErrorsAsToastMessage(error as Error);
    } finally {
      isSavingName = false;
    }
  };

  const handleUpdateDescription = async (description: string) => {
    isSavingDescription = true;
    try {
      await itemsFeed.updateDetails({ description });
    } catch (error: unknown) {
      printErrorsAsToastMessage(error as Error);
    } finally {
      isSavingDescription = false;
    }
  };
</script>

<svelte:head>
  <title>{itemsFeed.collection?.name ?? 'Collection'} | Slink</title>
</svelte:head>

<main in:fade={{ duration: 500 }} class="min-h-full">
  <div
    class="container mx-auto px-4 sm:px-6 lg:px-8 py-8"
    use:skeleton={{ feed: itemsFeed }}
  >
    <div class="mb-8">
      {#if isOwner}
        <BackLink href="/collections" class="mb-4">
          Back to Collections
        </BackLink>
      {/if}

      {#if itemsFeed.collection}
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
                    value={itemsFeed.collection.name}
                    type="input"
                    placeholder="Collection name..."
                    emptyText="Add a name..."
                    isLoading={isSavingName}
                    showActions={false}
                    class="[&_button]:py-1 [&_button]:px-2 [&_button]:-mx-2 [&_input]:py-1 [&_input]:px-2 [&_input]:text-lg [&_input]:font-semibold [&_span]:text-lg [&_span]:font-semibold [&_span]:text-foreground"
                    on={{ change: handleUpdateName }}
                  />
                {:else}
                  <h1 class="text-lg font-semibold text-foreground truncate">
                    {itemsFeed.collection.name}
                  </h1>
                {/if}
                <div
                  class="flex items-center gap-2 text-sm text-foreground-muted"
                >
                  <span>
                    {itemsFeed.collection.itemCount ?? itemsFeed.items.length} items
                  </span>
                  <span class="text-border-strong">·</span>
                  <FormattedDate
                    date={itemsFeed.collection.createdAt.timestamp}
                  />
                </div>
              </div>
            </div>
            {#if isOwner}
              <EditableText
                value={itemsFeed.collection.description ?? ''}
                type="textarea"
                placeholder="Add a description..."
                emptyText="Click to add a description..."
                isLoading={isSavingDescription}
                class="mt-3 ml-13"
                on={{ change: handleUpdateDescription }}
              />
            {:else if itemsFeed.collection.description}
              <p class="text-sm text-foreground-muted mt-3 ml-13">
                {itemsFeed.collection.description}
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
                  bind:open={sharePopoverOpen}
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
                      <h3 class={shareIntro.title()}>Share this collection</h3>
                      <p class={shareIntro.description()}>
                        Create a public link. Anyone with the link will be able
                        to view this collection.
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
              onChange={handleViewPreferencesChange}
            />
          </div>
        </div>
      {/if}
    </div>

    {#if itemsFeed.showSkeleton}
      <div in:fade={{ duration: 200 }}>
        <ExploreSkeleton count={12} />
      </div>
    {:else if itemsFeed.hasError}
      <div in:fade={{ duration: 200 }}>
        <EmptyState
          kind="no-results"
          tone="danger"
          icon="ph:folder-notch-open-duotone"
          title="Collection not found"
          description="This collection doesn't exist or you don't have permission to view it."
        />
      </div>
    {:else if itemsFeed.isEmpty}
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
                href={routes.general.uploadToCollection(data.collectionId)}
              >
                <Icon icon="ph:plus" class="h-4 w-4" />
                Add images
              </Button>
            {/if}
          {/snippet}
        </EmptyState>
      </div>
    {:else if itemsFeed.items.length > 0}
      <Masonry items={itemsFeed.items} class="gap-4">
        {#snippet itemTemplate(item)}
          {#if item.item}
            {@const image = item.item}
            <div
              in:fly={{ y: 20, duration: 300, delay: Math.random() * 100 }}
              class="group break-inside-avoid overflow-hidden rounded-lg border border-border bg-card/60 transition-all duration-200 hover:border-border-strong hover:shadow-md dark:hover:shadow-surface-inverse/50 cursor-pointer"
              onclick={() => openPostViewer(image.id)}
              onkeydown={(e) => e.key === Key.Enter && openPostViewer(image.id)}
              role="button"
              tabindex="0"
            >
              <div class="relative">
                <ImagePlaceholder
                  uniqueId={image.id}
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

                <div class="absolute bottom-2 left-2 flex items-center gap-1.5">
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
                  <div class="absolute bottom-2 right-2">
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
                    url: item.url ?? `/image/${image.attributes.fileName}`,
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
                    <CollectionItemDropdown
                      loading={removingItems.has(item.itemId)}
                      onRemove={() => handleRemoveItem(item)}
                    />
                  {/if}
                </div>

                {#if image.attributes.description?.trim()}
                  <p class="mt-3 text-sm text-foreground-muted leading-relaxed">
                    <ExpandableText
                      maxLines={2}
                      text={image.attributes.description}
                    />
                  </p>
                {/if}
              </div>
            </div>
          {/if}
        {/snippet}
      </Masonry>

      {#if itemsFeed.hasMore}
        {#if settings.collections.loadStrategy === 'infinite_scroll'}
          <div
            class="flex justify-center mt-12 h-10"
            use:intersect={{
              enabled: itemsFeed.hasMore && !itemsFeed.isLoading,
              onEnter: () => itemsFeed.nextPage({ debounce: 300 }),
            }}
          >
            {#if itemsFeed.isLoading}
              <div
                class="flex items-center gap-2 text-sm text-foreground-muted"
              >
                <Icon icon="ph:circle-notch" class="h-4 w-4 animate-spin" />
                <span>Loading more</span>
              </div>
            {/if}
          </div>
        {:else}
          <div class="flex justify-center mt-12">
            <LoadMoreButton
              visible={itemsFeed.hasMore}
              loading={itemsFeed.isLoading}
              onclick={() => itemsFeed.nextPage({ debounce: 300 })}
              variant="modern"
              rounded="full"
            />
          </div>
        {/if}
      {/if}
    {/if}
  </div>
</main>

<PostViewer />
