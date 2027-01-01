<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import {
    CardActionsOverlay,
    LicenseInfo,
    Moderation,
    Summary,
    ViewCountBadge,
  } from '@slink/feature/Media';
  import MediaTrigger from '@slink/feature/Media/Trigger.svelte';
  import { Tile } from '@slink/feature/Resource';
  import { TagChips } from '@slink/feature/Tag';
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
  {#each items as item, index (item.id)}
    <li
      in:fly={{ y: 20, duration: 300, delay: index * 50 }}
      out:fade={{ duration: 200 }}
    >
      {#if hasMedia(item)}
        <div class={theme.root()} data-slot="media-card">
          <MediaTrigger {item} />
          <div class={theme.listRail()}>
            <div class={theme.frame()}>
              <Tile
                {item}
                fit="cover"
                class="transition-transform duration-300 group-hover:scale-105 motion-reduce:transform-none motion-reduce:transition-none"
              />
            </div>

            <div class={theme.badges()}>
              <ViewCountBadge count={item.views} variant="overlay" />
              {@render badge?.(item)}
            </div>

            <CardActionsOverlay {item} />
          </div>

          <div class={theme.body()}>
            <div class={theme.header()}>
              <div class={theme.avatarWrapper()}>
                <UserAvatar size="sm" user={item.owner} />
                <p class={theme.name()}>
                  {item.owner.displayName}
                </p>
              </div>
              {#if item.bookmarkCount > 0}
                <span class={theme.bookmark()}>
                  <Icon icon="ph:bookmark-simple-fill" class="h-3.5 w-3.5" />
                  {item.bookmarkCount}
                </span>
              {/if}
              {#if userIsAdmin}
                <StopPropagation class="relative z-20">
                  <Moderation {item} />
                </StopPropagation>
              {/if}
            </div>

            {#if item.description?.trim()}
              <p class={theme.description()}>
                {item.description}
              </p>
            {:else}
              <p class={theme.noDescription()}>No description</p>
            {/if}

            <Summary {item} gap="md" showBookmarkCount={false} />

            {#if item.tags?.length || (licensingEnabled && item.media.license)}
              <div class={theme.tags()}>
                {#if item.tags?.length}
                  <StopPropagation>
                    <TagChips
                      variant="neon"
                      showCount={false}
                      removable={false}
                      tags={item.tags}
                      maxVisible={3}
                      disableHover
                    />
                  </StopPropagation>
                {/if}
                {#if licensingEnabled && item.media.license}
                  <LicenseInfo
                    license={item.media.license}
                    variant="inline"
                    size="sm"
                  />
                {/if}
              </div>
            {/if}
          </div>
        </div>
      {:else if isCollection(item)}
        {@const { name, itemCount } = item.collection}
        <div class={theme.root()}>
          <a
            href={routes.collection.detail(item.id)}
            class={theme.link()}
            aria-label={name}
          ></a>
          <div class={theme.listRail()}>
            <div class={theme.frame()}>
              <Tile {item} class="h-full w-full" />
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
        {@render unavailable?.(item)}
      {/if}
    </li>
  {/each}
</ul>
