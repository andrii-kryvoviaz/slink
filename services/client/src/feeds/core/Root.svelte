<script lang="ts">
  import { type Snippet, onMount } from 'svelte';

  import { type Scope, provide } from './context';

  interface Props {
    feed: Scope['feed'];
    children: Snippet;
  }

  let { feed, children }: Props = $props();

  provide({
    get feed() {
      return feed;
    },
    get table() {
      return feed.table;
    },
  });

  onMount(() => feed.connect());
</script>

{@render children()}
