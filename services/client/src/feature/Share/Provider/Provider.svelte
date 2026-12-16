<script lang="ts">
  import { Share } from '@slink/feature/Share/State/Context';
  import type { Snippet } from 'svelte';

  import { provide } from '@slink/lib/state/use';

  interface Props {
    state: Share;
    children: Snippet;
  }

  let { state, children }: Props = $props();
  provide(Share, state);
</script>

{@render children()}
