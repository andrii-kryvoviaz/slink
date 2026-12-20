<script lang="ts">
  import Provider from '@slink/feature/Share/Provider/Provider.svelte';
  import { Share, item } from '@slink/feature/Share/State/State.svelte';
  import { type Snippet, untrack } from 'svelte';

  import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

  import { use } from '@slink/lib/state';

  let {
    share,
    children,
  }: {
    share: ShareListItemResponse;
    children: Snippet<[Share]>;
  } = $props();

  const state = use(
    Share,
    untrack(() => item(share)),
  );
</script>

<Provider {state}>
  {@render children(state)}
</Provider>
