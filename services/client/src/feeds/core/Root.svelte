<script lang="ts">
  import { type Snippet, onMount } from 'svelte';

  import { provide } from '@slink/lib/state/use';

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
  const state = new Listing(scope);
  provide(Listing, state);
</script>

{@render children()}
