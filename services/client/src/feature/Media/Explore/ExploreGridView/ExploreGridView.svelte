<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import { Masonry } from '@slink/feature/Layout';
  import { MediaCard, Moderation } from '@slink/feature/Media';
  import { Tile } from '@slink/feature/Resource';

  import { plural } from '#lib/utils/i18n/index.js';
  import { fly } from 'svelte/transition';

  import { hasMedia } from '@slink/api/Response/Resource/ResourceResponse';

  import { routes } from '@slink/utils/url';

  import { exploreCardTheme } from '../ExploreView.theme';
  import { isCollection } from '../ExploreView.types';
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
  {#snippet itemTemplate(item)}
    {#if hasMedia(item)}
      <MediaCard {item} {badge} showLicense={licensingEnabled}>
        {#snippet menu()}
          {#if userIsAdmin}
            <StopPropagation class="relative z-20">
              <Moderation {item} />
            </StopPropagation>
          {/if}
        {/snippet}
      </MediaCard>
    {:else if isCollection(item)}
      {@const { name, itemCount } = item.collection}
      <div
        in:fly={{ y: 20, duration: 300, delay: Math.random() * 100 }}
        class={theme.root()}
      >
        <a
          href={routes.collection.detail(item.id)}
          class={theme.link()}
          aria-label={name}
        ></a>
        <Tile {item} class="aspect-4/3 w-full" />
        <div class={theme.body()}>
          <p class={theme.name()}>{name}</p>
          <p class={theme.date()}>
            {plural(itemCount, ['# item', '# items'])}
          </p>
        </div>
      </div>
    {:else}
      {@render unavailable?.(item)}
    {/if}
  {/snippet}
</Masonry>
