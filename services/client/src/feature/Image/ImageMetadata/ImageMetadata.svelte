<script lang="ts">
  import { formatMimeType } from '@slink/feature/Image/utils/formatMimeType';
  import { FormattedDate } from '@slink/feature/Text';

  import { bytesToSize } from '#lib/utils/bytesConverter.js';
  import { plural } from '#lib/utils/i18n/index.js';

  import type { ImageItem } from '@slink/api/Response';

  import { metadataContainerTheme } from './ImageMetadata.theme';

  type Gap = 'sm' | 'md';

  interface Props {
    item: ImageItem;
    gap?: Gap;
    showBookmarkCount?: boolean;
  }

  let { item, gap = 'sm', showBookmarkCount = true }: Props = $props();
</script>

<div class={metadataContainerTheme({ gap })}>
  <span class="font-semibold text-foreground-muted">
    {formatMimeType(item.media.mimeType)}
  </span>
  <span>{item.media.width}×{item.media.height}</span>
  <span>{bytesToSize(item.media.size)}</span>
  {#if showBookmarkCount && item.bookmarkCount > 0}
    <span>{plural(item.bookmarkCount, ['# bookmark', '# bookmarks'])}</span>
  {/if}
  <FormattedDate date={item.createdAt.timestamp} />
</div>
