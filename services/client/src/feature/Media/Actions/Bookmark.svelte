<script lang="ts">
  import * as Control from '@slink/ui/components/control';

  import { use } from '@slink/lib/state';

  import { Bookmark } from '../Bookmark/Bookmark.svelte';
  import { State } from './State.svelte';

  const bookmark = use(Bookmark, use(State));

  const label = $derived.by(() => {
    if (bookmark.saved) return 'Remove bookmark';
    return 'Save';
  });
</script>

<Control.Item {label} action={bookmark.toggle} pressed={bookmark.saved}>
  {#if bookmark.saved}
    <Control.Icon name="ph:bookmark-simple-fill" />
  {:else}
    <Control.Icon name="ph:bookmark-simple" />
  {/if}
  {#if bookmark.count > 0}
    <Control.Count>{bookmark.count}</Control.Count>
  {/if}
</Control.Item>
