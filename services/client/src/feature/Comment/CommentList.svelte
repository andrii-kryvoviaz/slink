<script lang="ts">
  import { page } from '$app/state';

  import type { AuthenticatedUser } from '@slink/api/Response';

  import { StateProvider, use } from '@slink/lib/state';
  import { Comments, Input } from '@slink/lib/state/Comments.svelte';

  import List from './List.svelte';

  let {
    imageId,
    imageOwnerId,
    currentUser,
    onClose,
  }: {
    imageId: string;
    imageOwnerId: string;
    currentUser: AuthenticatedUser | null;
    onClose?: () => void;
  } = $props();

  use.provide(Input, {
    get image() {
      return imageId;
    },
    get order() {
      return page.data.settings.comment.sortOrder;
    },
    set order(value) {
      page.data.settings.comment.sortOrder = value;
    },
  });
</script>

{#key imageId}
  <StateProvider slices={{ Comments }}>
    <List {imageOwnerId} {currentUser} {onClose} />
  </StateProvider>
{/key}
