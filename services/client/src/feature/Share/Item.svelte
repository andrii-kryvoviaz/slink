<script lang="ts">
  import Provider from '@slink/feature/Share/Provider/Provider.svelte';
  import { type Share, item } from '@slink/feature/Share/State/State.svelte';
  import type { Rows } from '@slink/feature/Share/State/State.svelte';
  import { type Snippet, untrack } from 'svelte';

  import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

  let {
    share,
    feed,
    onUnpublished,
    children,
  }: {
    share: ShareListItemResponse;
    feed?: Rows;
    onUnpublished?: (id: string) => Promise<void> | void;
    children: Snippet<[Share]>;
  } = $props();

  const state = untrack(() =>
    item(share, { feed, unpublished: onUnpublished }),
  );
</script>

<Provider {state}>
  {@render children(state)}
</Provider>
