<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import BookmarkButton from '@slink/feature/Image/BookmarkButton/BookmarkButton.svelte';
  import CopyLinkButton from '@slink/feature/Image/CopyLinkButton/CopyLinkButton.svelte';
  import DownloadButton from '@slink/feature/Image/DownloadButton/DownloadButton.svelte';

  import type { MediaItem } from '@slink/api/Response';

  import { account } from '@slink/lib/auth/account.svelte';

  interface Props {
    image: MediaItem;
    showBookmark?: boolean;
  }

  let { image, showBookmark = true }: Props = $props();
</script>

<div
  class="absolute top-2 right-2 z-20 flex items-center gap-1.5 opacity-0 group-hover:opacity-100 focus-within:opacity-100 pointer-coarse:opacity-100 has-[[data-state=open]]:opacity-100 transition-opacity duration-200"
>
  <StopPropagation>
    <DownloadButton
      imageUrl={image.media.url}
      fileName={image.media.fileName}
      size="sm"
      variant="overlay"
    />
  </StopPropagation>
  {#if account.is(image.owner.id)}
    <StopPropagation>
      <CopyLinkButton {image} variant="overlay" />
    </StopPropagation>
  {:else if showBookmark}
    <StopPropagation>
      <BookmarkButton {image} size="sm" variant="overlay" />
    </StopPropagation>
  {/if}
</div>
