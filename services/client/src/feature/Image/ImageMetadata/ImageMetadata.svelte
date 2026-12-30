<script lang="ts">
  import { formatMimeType } from '@slink/feature/Image/utils/formatMimeType';
  import { trait } from '@slink/feature/Resource/traits';
  import { FormattedDate } from '@slink/feature/Text';

  import { plural } from '#lib/utils/i18n/index.js';

  import type { MediaItem } from '@slink/api/Response';

  import { metadataContainerTheme } from './ImageMetadata.theme';

  type Gap = 'sm' | 'md';

  interface Props {
    item: MediaItem;
    gap?: Gap;
    showBookmarkCount?: boolean;
  }

  let { item, gap = 'sm', showBookmarkCount = true }: Props = $props();
</script>

<div class={metadataContainerTheme({ gap })}>
  <span class="font-semibold text-foreground-muted">
    {formatMimeType(item.media.mimeType)}
  </span>
  {#each trait(item).details(item) as detail}
    <span>{detail}</span>
  {/each}
  {#if showBookmarkCount && item.bookmarkCount > 0}
    <span>{plural(item.bookmarkCount, ['# bookmark', '# bookmarks'])}</span>
  {/if}
  <FormattedDate date={item.createdAt.timestamp} />
</div>
