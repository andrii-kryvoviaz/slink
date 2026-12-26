<script lang="ts">
  import ImagePlaceholder from '@slink/feature/Image/Placeholder/ImagePlaceholder.svelte';
  import type { ComponentProps } from 'svelte';

  import type { ImageItem, ResourceItem } from '@slink/api/Response';

  type Placeholder = Omit<
    ComponentProps<typeof ImagePlaceholder>,
    'src' | 'alt' | 'metadata'
  >;

  interface Props extends Placeholder {
    item: ResourceItem | Pick<ImageItem, 'type' | 'media'>;
    src?: string;
  }

  let { item, src, ...placeholder }: Props = $props();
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
    {...placeholder}
  />
{/if}
