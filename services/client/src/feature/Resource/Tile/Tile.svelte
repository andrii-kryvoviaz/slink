<script lang="ts">
  import ImagePlaceholder from '@slink/feature/Image/Placeholder/ImagePlaceholder.svelte';
  import { LazyImage } from '@slink/ui/components/lazy-image';
  import type { ComponentProps } from 'svelte';

  import Icon from '@iconify/svelte';

  import type { MediaItem, ResourceItem } from '@slink/api/Response';

  import { cn } from '@slink/utils/ui';

  type Placeholder = Omit<
    ComponentProps<typeof ImagePlaceholder>,
    'src' | 'alt' | 'metadata'
  >;

  interface Props extends Placeholder {
    item: ResourceItem | Pick<MediaItem, 'type' | 'media'>;
    src?: string;
  }

  let { item, src, ...rest }: Props = $props();
</script>

{#if item.type === 'image'}
  <ImagePlaceholder
    src={src ?? item.media.url}
    alt={item.media.alt}
    metadata={{
      width: item.media.width,
      height: item.media.height,
      mimeType: item.media.mimeType,
      size: item.media.size,
    }}
    {...rest}
  />
{:else if item.type === 'collection'}
  <LazyImage
    src={item.collection.coverUrl ?? undefined}
    alt={item.collection.name}
    class="h-full w-full object-cover"
    containerClass={cn('overflow-hidden bg-muted', rest.class)}
  >
    {#snippet placeholder()}
      <Icon
        icon="ph:folder-simple-duotone"
        class="h-12 w-12 text-foreground-subtle"
      />
    {/snippet}
  </LazyImage>
{/if}
