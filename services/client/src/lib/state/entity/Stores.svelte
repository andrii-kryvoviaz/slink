<script lang="ts">
  import type { Snippet } from 'svelte';

  import { setCollections, setImages, setTags, setUsers } from './index';
  import { Store } from './store.svelte';

  let { children }: { children: Snippet } = $props();

  setImages(new Store());
  setUsers(new Store());
  setTags(new Store());
  setCollections(new Store());
</script>

{@render children()}
