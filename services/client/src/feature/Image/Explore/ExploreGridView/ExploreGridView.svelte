<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import {
    AdminImageDropdown,
    CardActionsOverlay,
    DimensionsBadge,
    LicenseInfo,
    ViewCountBadge,
  } from '@slink/feature/Image';
  import MediaTrigger from '@slink/feature/Image/Trigger.svelte';
  import { Masonry } from '@slink/feature/Layout';
  import { Tile } from '@slink/feature/Resource';
  import { ExpandableText, FormattedDate } from '@slink/feature/Text';
  import { UserAvatar } from '@slink/feature/User';

  import Icon from '@iconify/svelte';
  import { fly } from 'svelte/transition';

  import { exploreCardTheme } from '../ExploreView.theme';
  import { hasMedia } from '../ExploreView.types';
  import type { ExploreViewProps } from '../ExploreView.types';

  let {
    items = [],
    licensingEnabled,
    userIsAdmin,
    badge,
    unavailable,
  }: ExploreViewProps = $props();

  const theme = exploreCardTheme();
</script>

<Masonry {items}>
  {#snippet itemTemplate(image)}
    {#if hasMedia(image)}
      <div
        in:fly={{ y: 20, duration: 300, delay: Math.random() * 100 }}
        class={theme.root()}
        data-slot="media-card"
      >
        <MediaTrigger {image} />
        <div class={theme.imageWrapper()}>
          <Tile item={image} />

          <div class={theme.overlay()}></div>

          <div class={theme.expandOverlay()}>
            <div class={theme.expandCircle()}>
              <Icon
                icon="ph:arrows-out"
                class="w-7 h-7 text-on-surface-inverse"
              />
            </div>
          </div>

          <div class={theme.badges()}>
            <ViewCountBadge count={image.views} variant="overlay" />
            <DimensionsBadge
              width={image.media.width}
              height={image.media.height}
              variant="overlay"
            />
            {@render badge?.(image)}
          </div>

          {#if licensingEnabled && image.media.license}
            <div class={theme.licenseWrapper()}>
              <LicenseInfo
                license={image.media.license}
                variant="overlay"
                size="sm"
              />
            </div>
          {/if}

          <CardActionsOverlay
            image={{
              id: image.id,
              fileName: image.media.fileName,
              url: image.media.url,
              ownerId: image.owner.id,
            }}
            bookmark={{
              isBookmarked: image.isBookmarked,
              count: image.bookmarkCount,
            }}
          />
        </div>

        <div class={theme.body()}>
          <div class={theme.avatarRow()}>
            <UserAvatar size="sm" user={image.owner} />
            <div class={theme.nameWrapper()}>
              <p class={theme.name()}>
                {image.owner.displayName}
              </p>
              <div class={theme.date()}>
                <FormattedDate date={image.createdAt.timestamp} />
              </div>
            </div>
            {#if userIsAdmin}
              <StopPropagation class="relative z-20">
                <AdminImageDropdown {image} />
              </StopPropagation>
            {/if}
          </div>

          {#if image.description?.trim()}
            <div class={theme.description()}>
              <ExpandableText maxLines={2} text={image.description} />
            </div>
          {/if}
        </div>
      </div>
    {:else}
      {@render unavailable?.(image)}
    {/if}
  {/snippet}
</Masonry>
