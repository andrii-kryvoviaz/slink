<script lang="ts">
  import { Link } from '@slink/ui/components/link';

  import type { ImageItem } from '@slink/api/Response';

  interface Props {
    item: ImageItem;
  }

  let { item }: Props = $props();
</script>

<Link
  href="/info/{item.id}"
  class="text-sm font-medium text-foreground hover:text-accent transition-colors truncate max-w-[200px] inline-block"
  title={item.media.fileName}
>
  {item.media.fileName}
</Link>
