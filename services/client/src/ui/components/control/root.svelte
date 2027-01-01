<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { type Input, Panels } from './panels.svelte';

  type Props = Input & { children: Snippet };

  let { drivers, children }: Props = $props();

  use(Panels, {
    get drivers() {
      return drivers;
    },
  });
</script>

{@render children()}
