<script lang="ts">
  import { Tile } from '@slink/feature/Resource';
  import { Link } from '@slink/ui/components/link';

  import type { ImageItem } from '@slink/api/Response';

  import { PreviewUrl } from '@slink/utils/url';

  interface Props {
    item: ImageItem;
  }

  let { item }: Props = $props();
</script>

<Link
  href="/info/{item.id}"
  class="block w-12 h-12 rounded-md overflow-hidden shrink-0"
>
  <Tile
    {item}
    src={PreviewUrl.image(item.media.fileName, {
      width: 96,
      height: 96,
      crop: true,
      format: 'webp',
    })}
    keepAspectRatio={false}
    objectFit="cover"
    class="h-full w-full"
  />
</Link>
