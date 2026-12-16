<script lang="ts">
  import { Listing } from '@slink/feeds/core/context';
  import { type Snippet, onDestroy } from 'svelte';

  import type { ViewMode } from '@slink/lib/settings';
  import { use } from '@slink/lib/state/use';

  import * as layout from './state.svelte';

  interface Props {
    is: ViewMode;
    pageSize?: boolean;
    children: Snippet;
  }

  let { is, pageSize = true, children }: Props = $props();

  const { feed } = use(Listing);

  onDestroy(
    use(layout.Layout).register({
      get is() {
        return is;
      },
      get pageSize() {
        return pageSize;
      },
      body,
    }),
  );
</script>

{#snippet body()}
  <div class="contents" inert={feed.replacing}>
    {@render children()}
  </div>
{/snippet}
