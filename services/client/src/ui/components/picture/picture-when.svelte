<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Loading, type Status } from './loading.svelte';

  let snippets: { [Name in Status]?: Snippet } = $props();

  const loading = use(Loading);
</script>

{@render snippets[loading.status]?.()}
