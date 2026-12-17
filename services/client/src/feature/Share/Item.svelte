<script lang="ts">
  import Provider from '@slink/feature/Share/Provider/Provider.svelte';
  import { type Share, item } from '@slink/feature/Share/State/State.svelte';
  import { type Snippet, untrack } from 'svelte';

  import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

  let {
    share,
    children,
  }: {
    share: ShareListItemResponse;
    children: Snippet<[Share]>;
  } = $props();

  const state = untrack(() => item(share));
</script>

<Provider {state}>
  {@render children(state)}
</Provider>
