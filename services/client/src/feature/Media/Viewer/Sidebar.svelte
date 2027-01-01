<script lang="ts">
  import { CommentList } from '@slink/feature/Comment';
  import * as Actions from '@slink/feature/Media/Actions';
  import LicenseInfo from '@slink/feature/Media/License/LicenseInfo.svelte';
  import { Badge, FormattedDate } from '@slink/feature/Text';
  import { UserAvatar } from '@slink/feature/User';
  import * as Collapsible from '@slink/ui/components/collapsible';
  import * as Control from '@slink/ui/components/control';
  import * as Toolbar from '@slink/ui/components/toolbar';

  import { plural } from '#lib/utils/i18n/index.js';
  import Icon from '@iconify/svelte';

  import type { MediaItem } from '@slink/api/Response';

  import { account } from '@slink/lib/auth/account.svelte';
  import { features } from '@slink/lib/settings';
  import { use } from '@slink/lib/state';
  import { Viewer } from '@slink/lib/state/PostViewerState.svelte';

  import Comments from './Comments.svelte';
  import Description from './Description.svelte';

  interface Props {
    item: MediaItem;
    isActive?: boolean;
  }

  let { item, isActive = false }: Props = $props();

  const viewer = use(Viewer);
  const hasDescription = $derived(Boolean(item.description?.trim()));

  function describe(open: boolean) {
    if (open) viewer.collapsed.delete(item.id);
    else viewer.collapsed.add(item.id);
  }
</script>

<div class="flex flex-col w-full h-full gap-4">
  <div
    class="shrink-0 bg-on-surface-inverse/5 backdrop-blur-sm rounded-2xl p-4"
  >
    <div class="flex items-center gap-3">
      <UserAvatar size="md" class="lg:hidden" user={item.owner} />
      <UserAvatar size="lg" class="hidden lg:block" user={item.owner} />
      <div class="flex-1 min-w-0">
        <span
          class="block font-medium text-on-surface-inverse text-sm truncate"
        >
          {item.owner.displayName}
        </span>
        <div class="text-xs text-on-surface-inverse/50">
          <FormattedDate date={item.createdAt.timestamp} />
        </div>
      </div>
      <div class="flex items-center gap-2 lg:hidden">
        <Badge variant="glass" size="xs">
          <Icon icon="heroicons:eye" class="w-3 h-3 mr-1" />
          {item.views}
        </Badge>
        <Badge variant="glass" size="xs">
          <Icon icon="heroicons:photo" class="w-3 h-3 mr-1" />
          {item.media.width}×{item.media.height}
        </Badge>
      </div>
    </div>

    <div class="hidden lg:flex items-center justify-between mt-4">
      <div class="flex items-center gap-2">
        <Badge variant="glass" size="sm" class="whitespace-nowrap">
          <Icon icon="heroicons:eye" class="w-3.5 h-3.5 mr-1.5" />
          {plural(item.views, ['# view', '# views'])}
        </Badge>
        <Badge variant="glass" size="sm" class="whitespace-nowrap">
          <Icon icon="heroicons:photo" class="w-3.5 h-3.5 mr-1.5" />
          {item.media.width}×{item.media.height}
        </Badge>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <Actions.Root {item}>
          <Control.Toolbar>
            <Actions.Download href={item.media.url} />
            {#if account.is(item.owner.id)}
              <Toolbar.Separator />
              <Actions.Copy />
            {:else if item.isPublic}
              <Toolbar.Separator />
              <Actions.Bookmark />
            {/if}
          </Control.Toolbar>
        </Actions.Root>
      </div>
    </div>

    {#if features.licensing && item.media.license}
      <div class="mt-4 text-right">
        <LicenseInfo license={item.media.license} size="sm" variant="text" />
      </div>
    {/if}

    {#if hasDescription}
      <Collapsible.Root
        bind:open={() => !viewer.collapsed.has(item.id), describe}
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
            <Description
              text={item.description ?? ''}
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
        mediaId={item.id}
        owner={item.owner.id}
        onClose={viewer.dismiss}
      />
    {:else}
      <Comments />
    {/if}
  </div>
</div>
