<script lang="ts">
  import { CommentList } from '@slink/feature/Comment';
  import BookmarkButton from '@slink/feature/Image/BookmarkButton/BookmarkButton.svelte';
  import CopyLinkButton from '@slink/feature/Image/CopyLinkButton/CopyLinkButton.svelte';
  import DownloadButton from '@slink/feature/Image/DownloadButton/DownloadButton.svelte';
  import LicenseInfo from '@slink/feature/Image/License/LicenseInfo.svelte';
  import { Badge, FormattedDate } from '@slink/feature/Text';
  import { UserAvatar } from '@slink/feature/User';
  import * as Collapsible from '@slink/ui/components/collapsible';
  import * as Toolbar from '@slink/ui/components/toolbar';

  import Icon from '@iconify/svelte';

  import { account } from '@slink/lib/auth/account.svelte';
  import { features } from '@slink/lib/settings';
  import { use } from '@slink/lib/state';
  import {
    type MediaItem,
    Viewer,
  } from '@slink/lib/state/PostViewerState.svelte';

  import CommentsSkeleton from './CommentsSkeleton.svelte';
  import PostViewerDescription from './PostViewerDescription.svelte';

  interface Props {
    image: MediaItem;
    isActive?: boolean;
  }

  let { image, isActive = false }: Props = $props();

  const viewer = use(Viewer);
  const hasDescription = $derived(Boolean(image.description?.trim()));

  function describe(open: boolean) {
    if (open) viewer.collapsed.delete(image.id);
    else viewer.collapsed.add(image.id);
  }
</script>

<div class="flex flex-col w-full h-full gap-4">
  <div
    class="shrink-0 bg-on-surface-inverse/5 backdrop-blur-sm rounded-2xl p-4"
  >
    <div class="flex items-center gap-3">
      <UserAvatar size="md" class="lg:hidden" user={image.owner} />
      <UserAvatar size="lg" class="hidden lg:block" user={image.owner} />
      <div class="flex-1 min-w-0">
        <span
          class="block font-medium text-on-surface-inverse text-sm truncate"
        >
          {image.owner.displayName}
        </span>
        <div class="text-xs text-on-surface-inverse/50">
          <FormattedDate date={image.createdAt.timestamp} />
        </div>
      </div>
      <div class="flex items-center gap-2 lg:hidden">
        <Badge variant="glass" size="xs">
          <Icon icon="heroicons:eye" class="w-3 h-3 mr-1" />
          {image.views}
        </Badge>
        {#if 'media' in image}
          <Badge variant="glass" size="xs">
            <Icon icon="heroicons:photo" class="w-3 h-3 mr-1" />
            {image.media.width}×{image.media.height}
          </Badge>
        {/if}
      </div>
    </div>

    <div class="hidden lg:flex items-center justify-between mt-4">
      <div class="flex items-center gap-2">
        <Badge variant="glass" size="sm" class="whitespace-nowrap">
          <Icon icon="heroicons:eye" class="w-3.5 h-3.5 mr-1.5" />
          {image.views} views
        </Badge>
        {#if 'media' in image}
          <Badge variant="glass" size="sm" class="whitespace-nowrap">
            <Icon icon="heroicons:photo" class="w-3.5 h-3.5 mr-1.5" />
            {image.media.width}×{image.media.height}
          </Badge>
        {/if}
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <Toolbar.Root>
          {#if 'media' in image}
            <DownloadButton
              imageUrl={image.media.url}
              fileName={image.media.fileName}
              size="md"
              variant="toolbar"
              tooltipVariant="dark"
            />
          {/if}
          {#if image.type === 'image' && account.is(image.owner.id)}
            <Toolbar.Separator />
            <CopyLinkButton
              image={{ id: image.id, fileName: image.media.fileName }}
              variant="toolbar"
              tooltipVariant="dark"
            />
          {:else if image.isPublic}
            <Toolbar.Separator />
            <BookmarkButton
              imageId={image.id}
              imageOwnerId={image.owner.id}
              isBookmarked={image.isBookmarked}
              bookmarkCount={image.bookmarkCount}
              size="md"
              variant="toolbar"
              tooltipVariant="dark"
            />
          {/if}
        </Toolbar.Root>
      </div>
    </div>

    {#if features.licensing && image.type === 'image' && image.media.license}
      <div class="mt-4 text-right">
        <LicenseInfo license={image.media.license} size="sm" variant="text" />
      </div>
    {/if}

    {#if hasDescription}
      <Collapsible.Root
        bind:open={() => !viewer.collapsed.has(image.id), describe}
        class="mt-2 lg:mt-4"
      >
        <Collapsible.Trigger
          class="flex items-center justify-between w-full py-2 text-sm text-on-surface-inverse/70 hover:text-on-surface-inverse transition-colors group"
        >
          <span class="font-medium">Description</span>
          <Icon
            icon="heroicons:chevron-down"
            class="w-4 h-4 transition-transform duration-200 group-data-[state=open]:rotate-180"
          />
        </Collapsible.Trigger>
        <Collapsible.Content
          class="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down"
        >
          <div class="pt-2 pb-1">
            <PostViewerDescription
              text={image.description ?? ''}
              onClose={viewer.dismiss}
            />
          </div>
        </Collapsible.Content>
      </Collapsible.Root>
    {/if}
  </div>

  <div class="flex-1 min-h-0">
    {#if isActive}
      <CommentList
        imageId={image.id}
        owner={image.owner.id}
        onClose={viewer.dismiss}
      />
    {:else}
      <CommentsSkeleton />
    {/if}
  </div>
</div>
