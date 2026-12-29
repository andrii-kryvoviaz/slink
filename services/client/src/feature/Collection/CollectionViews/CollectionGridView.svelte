<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import { Masonry } from '@slink/feature/Layout';
  import { FormattedDate } from '@slink/feature/Text';
  import { LazyImage } from '@slink/ui/components/lazy-image';
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';
  import { fly } from 'svelte/transition';

  import type { CollectionItem } from '@slink/api/Response';

  interface Props {
    items: CollectionItem[];
    actions: Snippet<[CollectionItem]>;
  }

  let { items, actions }: Props = $props();
</script>

<Masonry
  {items}
  columns={{
    xs: 1,
    sm: 2,
    md: 2,
    lg: 3,
    xl: 4,
  }}
>
  {#snippet itemTemplate(collection)}
    {@const { name, coverUrl, itemCount } = collection.collection}
    <div
      in:fly={{ y: 20, duration: 300, delay: Math.random() * 100 }}
      class="group relative overflow-hidden rounded-lg border border-border bg-card transition-all duration-200 hover:border-border-strong hover:shadow-md dark:hover:shadow-surface-inverse/50"
    >
      <a href="/collection/{collection.id}" class="block">
        <div
          class="aspect-4/3 bg-muted flex items-center justify-center relative overflow-hidden"
        >
          <LazyImage
            src={coverUrl}
            alt={name}
            class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105"
            containerClass="w-full h-full"
          >
            {#snippet placeholder()}
              <Icon
                icon="ph:folder-simple-duotone"
                class="w-12 h-12 text-foreground-subtle group-hover:text-foreground-muted transition-colors"
              />
            {/snippet}
          </LazyImage>
          <div class="absolute bottom-2 left-2">
            <span
              class="flex items-center gap-1 px-2 py-1 rounded-full bg-scrim/40 backdrop-blur-md text-on-surface-inverse text-xs"
            >
              <Icon icon="ph:images" class="w-3.5 h-3.5" />
              {itemCount}
            </span>
          </div>
          <div class="absolute bottom-2 right-2">
            <span
              class="flex items-center gap-1 px-2 py-1 rounded-full bg-scrim/40 backdrop-blur-md text-on-surface-inverse text-xs"
            >
              <FormattedDate date={collection.createdAt.timestamp} />
            </span>
          </div>
        </div>
      </a>
      <div class="p-3 flex items-start justify-between gap-2">
        <a href="/collection/{collection.id}" class="flex-1 min-w-0">
          <h3 class="font-medium text-foreground truncate text-sm">
            {name}
          </h3>
          {#if collection.description}
            <p class="text-xs text-foreground-muted mt-1 line-clamp-2">
              {collection.description}
            </p>
          {/if}
        </a>
        <StopPropagation>
          {@render actions(collection)}
        </StopPropagation>
      </div>
    </div>
  {/snippet}
</Masonry>
