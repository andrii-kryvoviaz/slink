<script lang="ts">
  import type { Snippet } from 'svelte';

  import { provide } from '@slink/lib/state';

  import { Dropzone } from './context.svelte.js';

  interface Props {
    state: Dropzone;
    children?: Snippet;
  }

  let { state, children }: Props = $props();
  provide(Dropzone, state);
</script>

{@render children?.()}
