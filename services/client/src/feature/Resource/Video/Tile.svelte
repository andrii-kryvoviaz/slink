<script lang="ts">
  import { Posters } from '@slink/feature/Video';
  import * as Picture from '@slink/ui/components/picture';

  import type { VideoItem } from '@slink/api/Response';

  import { use } from '@slink/lib/state';

  import { PreviewUrl } from '@slink/utils/url';

  import type { TileProps } from '../types';
  import Duration from './Duration.svelte';
  import Mark from './Mark.svelte';

  let { item, src, fetchpriority, children, ...rest }: TileProps<VideoItem> =
    $props();

  const poster = use(Posters).wait(() => ({
    id: item.id,
    src: src ?? PreviewUrl.poster(item.media.url, {}),
    state: item.media.poster,
  }));
</script>

<Picture.Root
  src={poster.src}
  pending={poster.pending}
  ratio={Math.min(item.media.width / item.media.height, 16 / 9)}
  {...rest}
>
  <Picture.Image alt={item.media.alt} {fetchpriority} aside />
  <Mark />
  <Duration seconds={item.media.duration} />
  {@render children?.()}
</Picture.Root>
