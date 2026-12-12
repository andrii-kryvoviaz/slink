<script lang="ts">
  import { type Snippet, onDestroy } from 'svelte';

  import type { ViewMode } from '@slink/lib/settings';

  import { use } from '../context';
  import * as layout from './state.svelte';

  interface Props {
    is: ViewMode;
    pageSize?: boolean;
    children: Snippet;
  }

  let { is, pageSize = true, children }: Props = $props();

  const { feed } = use();

  onDestroy(
    layout.use().register({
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
