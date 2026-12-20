<script lang="ts">
  import { Share } from '@slink/feature/Share/State/Context';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  interface Props {
    state: Share;
    children: Snippet;
  }

  let { state, children }: Props = $props();
  use.provide(Share, state);
</script>

{@render children()}
