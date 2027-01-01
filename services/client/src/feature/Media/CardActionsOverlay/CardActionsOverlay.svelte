<script lang="ts">
  import { StopPropagation } from '@slink/feature/Action';
  import * as Actions from '@slink/feature/Media/Actions';
  import * as Control from '@slink/ui/components/control';

  import type { MediaItem } from '@slink/api/Response';

  import { account } from '@slink/lib/auth/account.svelte';

  interface Props {
    item: MediaItem;
    showBookmark?: boolean;
  }

  let { item, showBookmark = true }: Props = $props();
</script>

<StopPropagation>
  <Actions.Root {item}>
    <Control.Overlay
      class="absolute top-2 right-2 z-20 opacity-0 group-hover:opacity-100 focus-within:opacity-100 pointer-coarse:opacity-100 has-[[data-state=open]]:opacity-100 transition-opacity duration-200"
    >
      <Actions.Download href={item.media.url} />
      {#if account.is(item.owner.id)}
        <Actions.Copy />
      {:else if showBookmark}
        <Actions.Bookmark />
      {/if}
    </Control.Overlay>
  </Actions.Root>
</StopPropagation>
