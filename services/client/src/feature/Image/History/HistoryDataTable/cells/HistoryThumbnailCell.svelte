<script lang="ts">
  import { ImagePlaceholder } from '@slink/feature/Image';
  import { Link } from '@slink/ui/components/link';

  import type { ImageListingItem } from '@slink/api/Response';

  import { PreviewUrl } from '@slink/utils/url';

  interface Props {
    item: ImageListingItem;
  }

  let { item }: Props = $props();
</script>

<Link
  href="/info/{item.id}"
  class="block w-12 h-12 rounded-md overflow-hidden shrink-0"
>
  <ImagePlaceholder
    src={PreviewUrl.image(item.attributes.fileName, {
      width: 96,
      height: 96,
      crop: true,
      format: 'webp',
    })}
    alt={item.attributes.alt}
    metadata={item.metadata}
    uniqueId={item.id}
    showOpenInNewTab={false}
    showMetadata={false}
    keepAspectRatio={false}
    objectFit="cover"
    rounded={false}
    class="h-full w-full"
  />
</Link>
