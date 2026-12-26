<script lang="ts">
  import {
    CardActionsOverlay,
    DimensionsBadge,
    LicenseInfo,
    ViewCountBadge,
  } from '@slink/feature/Image';
  import MediaTrigger from '@slink/feature/Image/Trigger.svelte';
  import { Tile } from '@slink/feature/Resource';
  import { ExpandableText, FormattedDate } from '@slink/feature/Text';
  import { UserAvatar } from '@slink/feature/User';
  import type { Snippet } from 'svelte';
  import type { VariantProps } from 'tailwind-variants';

  import Icon from '@iconify/svelte';
  import { fly } from 'svelte/transition';

  import type { MediaItem } from '@slink/api/Response';

  import { exploreCardTheme } from '../ExploreView.theme';

  interface Props extends VariantProps<typeof exploreCardTheme> {
    media: MediaItem;
    showLicense: boolean;
    showBookmark?: boolean;
    badge?: Snippet<[MediaItem]>;
    menu?: Snippet;
  }

  let {
    media,
    showLicense,
    showBookmark = true,
    clickThrough,
    badge,
    menu,
  }: Props = $props();

  const theme = $derived(exploreCardTheme({ clickThrough }));
</script>

<div
  in:fly={{ y: 20, duration: 300, delay: Math.random() * 100 }}
  class={theme.root()}
  data-slot="media-card"
>
  <MediaTrigger image={media} />
  <div class={theme.imageWrapper()}>
    <Tile item={media} />

    <div class={theme.overlay()}></div>

    <div class={theme.expandOverlay()}>
      <div class={theme.expandCircle()}>
        <Icon icon="ph:arrows-out" class="w-7 h-7 text-on-surface-inverse" />
      </div>
    </div>

    <div class={theme.badges()}>
      <ViewCountBadge count={media.views} variant="overlay" />
      <DimensionsBadge
        width={media.media.width}
        height={media.media.height}
        variant="overlay"
      />
      {@render badge?.(media)}
    </div>

    {#if showLicense && media.media.license}
      <div class={theme.licenseWrapper()}>
        <LicenseInfo
          license={media.media.license}
          variant="overlay"
          size="sm"
        />
      </div>
    {/if}

    <CardActionsOverlay
      image={{
        id: media.id,
        fileName: media.media.fileName,
        url: media.media.url,
        ownerId: media.owner.id,
      }}
      bookmark={showBookmark
        ? { isBookmarked: media.isBookmarked, count: media.bookmarkCount }
        : undefined}
    />
  </div>

  <div class={theme.body()}>
    <div class={theme.avatarRow()}>
      <UserAvatar size="sm" user={media.owner} />
      <div class={theme.nameWrapper()}>
        <p class={theme.name()}>
          {media.owner.displayName}
        </p>
        <div class={theme.date()}>
          <FormattedDate date={media.createdAt.timestamp} />
        </div>
      </div>
      {@render menu?.()}
    </div>

    {#if media.description?.trim()}
      <div class={theme.description()}>
        <ExpandableText maxLines={2} text={media.description} />
      </div>
    {/if}
  </div>
</div>
