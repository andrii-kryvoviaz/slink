<script lang="ts">
  import { page } from '$app/state';

  import { StateProvider } from '@slink/lib/state';
  import { Comments } from '@slink/lib/state/Comments.svelte';

  import List from './List.svelte';

  let {
    mediaId,
    owner,
    onClose,
  }: {
    mediaId: string;
    owner: string;
    onClose?: () => void;
  } = $props();
</script>

{#key mediaId}
  <StateProvider
    slices={{ Comments }}
    input={{
      Comments: {
        get mediaId() {
          return mediaId;
        },
        get owner() {
          return owner;
        },
        get order() {
          return page.data.settings.comment.sortOrder;
        },
        set order(value) {
          page.data.settings.comment.sortOrder = value;
        },
      },
    }}
  >
    <List {onClose} />
  </StateProvider>
{/key}
