<script lang="ts">
  import * as Toolbar from '@slink/ui/components/toolbar';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Surface } from '../surface';
  import { toolbar } from './surfaces';

  let { children }: { children: Snippet } = $props();

  use.provide(Surface, toolbar);
</script>

<Toolbar.Root>
  {@render children()}
</Toolbar.Root>
