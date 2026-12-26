<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import {
    AdminImageDropdown,
    CardActionsOverlay,
    ImageMetadata,
    LicenseInfo,
    ViewCountBadge,
  } from '@slink/feature/Image';
  import MediaTrigger from '@slink/feature/Image/Trigger.svelte';
  import { Tile } from '@slink/feature/Resource';
  import { ImageTagList } from '@slink/feature/Tag';
  import { UserAvatar } from '@slink/feature/User';

  import { plural } from '#lib/utils/i18n/index.js';
  import Icon from '@iconify/svelte';
  import { fade, fly } from 'svelte/transition';

  import { hasMedia } from '@slink/api/Response/Resource/ResourceResponse';

  import { routes } from '@slink/utils/url';

  import { exploreListRowTheme } from '../ExploreView.theme';
  import { isCollection } from '../ExploreView.types';
  import type { ExploreViewProps } from '../ExploreView.types';

  let {
    items = [],
    licensingEnabled,
    userIsAdmin,
    badge,
    unavailable,
  }: ExploreViewProps = $props();

  const theme = exploreListRowTheme();
</script>

<ul class={theme.list()} role="list">
  {#each items as image, index (image.id)}
    <li
      in:fly={{ y: 20, duration: 300, delay: index * 50 }}
      out:fade={{ duration: 200 }}
    >
      {#if hasMedia(image)}
        <div class={theme.root()} data-slot="media-card">
          <MediaTrigger {image} />
          <div class={theme.listRail()}>
            <div class={theme.frame()}>
              <Tile
                item={image}
                keepAspectRatio={false}
                objectFit="cover"
                class="h-full w-full transition-transform duration-300 group-hover:scale-105 motion-reduce:transform-none motion-reduce:transition-none"
              />
            </div>

            <div class={theme.badges()}>
              <ViewCountBadge count={image.views} variant="overlay" />
              {@render badge?.(image)}
            </div>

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
            <div class={theme.header()}>
              <div class={theme.avatarWrapper()}>
                <UserAvatar size="sm" user={image.owner} />
                <p class={theme.name()}>
                  {image.owner.displayName}
                </p>
              </div>
              {#if image.bookmarkCount > 0}
                <span class={theme.bookmark()}>
                  <Icon icon="ph:bookmark-simple-fill" class="h-3.5 w-3.5" />
                  {image.bookmarkCount}
                </span>
              {/if}
              {#if userIsAdmin}
                <StopPropagation class="relative z-20">
                  <AdminImageDropdown {image} />
                </StopPropagation>
              {/if}
            </div>

            {#if image.description?.trim()}
              <p class={theme.description()}>
                {image.description}
              </p>
            {:else}
              <p class={theme.noDescription()}>No description</p>
            {/if}

            <ImageMetadata item={image} gap="md" showBookmarkCount={false} />

            {#if image.tags?.length || (licensingEnabled && image.media.license)}
              <div class={theme.tags()}>
                {#if image.tags?.length}
                  <StopPropagation>
                    <ImageTagList
                      imageId={image.id}
                      variant="neon"
                      showImageCount={false}
                      removable={false}
                      initialTags={image.tags}
                      maxVisible={3}
                      disableHover
                    />
                  </StopPropagation>
                {/if}
                {#if licensingEnabled && image.media.license}
                  <LicenseInfo
                    license={image.media.license}
                    variant="inline"
                    size="sm"
                  />
                {/if}
              </div>
            {/if}
          </div>
        </div>
      {:else if isCollection(image)}
        {@const { name, itemCount } = image.collection}
        <div class={theme.root()}>
          <a
            href={routes.collection.detail(image.id)}
            class={theme.link()}
            aria-label={name}
          ></a>
          <div class={theme.listRail()}>
            <div class={theme.frame()}>
              <Tile item={image} class="h-full w-full" />
            </div>
          </div>
          <div class={theme.body()}>
            <p class={theme.name()}>{name}</p>
            <p class={theme.noDescription()}>
              {plural(itemCount, ['# item', '# items'])}
            </p>
          </div>
        </div>
      {:else}
        {@render unavailable?.(image)}
      {/if}
    </li>
  {/each}
</ul>
