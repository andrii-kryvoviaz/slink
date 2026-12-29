<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import { AdminImageDropdown, MediaCard } from '@slink/feature/Image';
  import { Masonry } from '@slink/feature/Layout';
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
  {#snippet itemTemplate(image)}
    {#if hasMedia(image)}
      <MediaCard media={image} {badge} showLicense={licensingEnabled}>
        {#snippet menu()}
          {#if userIsAdmin}
            <StopPropagation class="relative z-20">
              <AdminImageDropdown {image} />
            </StopPropagation>
          {/if}
        {/snippet}
      </MediaCard>
    {:else if isCollection(image)}
      {@const { name, itemCount } = image.collection}
      <div
        in:fly={{ y: 20, duration: 300, delay: Math.random() * 100 }}
        class={theme.root()}
      >
        <a
          href={routes.collection.detail(image.id)}
          class={theme.link()}
          aria-label={name}
        ></a>
        <Tile item={image} class="aspect-4/3 w-full" />
        <div class={theme.body()}>
          <p class={theme.name()}>{name}</p>
          <p class={theme.date()}>
            {plural(itemCount, ['# item', '# items'])}
          </p>
        </div>
      </div>
    {:else}
      {@render unavailable?.(image)}
    {/if}
  {/snippet}
</Masonry>
