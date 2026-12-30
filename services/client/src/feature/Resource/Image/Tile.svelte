<script lang="ts">
  import * as Picture from '@slink/ui/components/picture';
  import type { ComponentProps, Snippet } from 'svelte';

  import type { ImageItem } from '@slink/api/Response';

  import type { TileProps } from '../types';

  type Image = ComponentProps<typeof Picture.Image>;

  interface Props extends TileProps<ImageItem> {
    fetchpriority?: Image['fetchpriority'];
    children?: Snippet;
  }

  let { item, src, fetchpriority, children, ...rest }: Props = $props();

  const stored = $derived(item.media.width / item.media.height);
  let ratio = $derived(stored);

  const measure: Image['onload'] = ({ currentTarget }) => {
    const { naturalWidth, naturalHeight } = currentTarget as HTMLImageElement;
    if (src && naturalWidth && naturalHeight) {
      ratio = naturalWidth / naturalHeight;
    }
  };
</script>

<Picture.Root src={src ?? item.media.url} {ratio} {...rest}>
  <Picture.Image alt={item.media.alt} {fetchpriority} onload={measure} />
  <Picture.When loaded={children} />
</Picture.Root>
