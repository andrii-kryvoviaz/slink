<script lang="ts">
  import { type Snippet, onMount } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Listing, type Scope } from './context';

  interface Props {
    feed: Scope['feed'];
    children: Snippet;
  }

  let { feed, children }: Props = $props();

  const scope: Scope = {
    get feed() {
      return feed;
    },
    get table() {
      return feed.table;
    },
  };

  onMount(() => feed.connect());
  use(Listing, scope);
</script>

{@render children()}
