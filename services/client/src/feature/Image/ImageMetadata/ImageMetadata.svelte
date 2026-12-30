<script lang="ts">
  import { trait } from '@slink/feature/Resource/traits';
  import { FormattedDate } from '@slink/feature/Text';

  import { plural } from '#lib/utils/i18n/index.js';

  import type { MediaItem } from '@slink/api/Response';

  import { features } from '@slink/lib/settings/features.svelte';
  import { label } from '@slink/lib/settings/formats';

  import { metadataContainerTheme } from './ImageMetadata.theme';

  type Gap = 'sm' | 'md';

  interface Props {
    item: MediaItem;
    gap?: Gap;
    showBookmarkCount?: boolean;
    showDate?: boolean;
  }

  let {
    item,
    gap = 'sm',
    showBookmarkCount = true,
    showDate = true,
  }: Props = $props();
</script>

<div class={metadataContainerTheme({ gap })}>
  <span class="font-semibold text-foreground-muted">
    {label(features.formats, item.media.mimeType)}
  </span>
  {#each trait(item).details(item) as detail}
    <span>{detail}</span>
  {/each}
  {#if showBookmarkCount && item.bookmarkCount > 0}
    <span>{plural(item.bookmarkCount, ['# bookmark', '# bookmarks'])}</span>
  {/if}
  {#if showDate}
    <FormattedDate date={item.createdAt.timestamp} />
  {/if}
</div>
