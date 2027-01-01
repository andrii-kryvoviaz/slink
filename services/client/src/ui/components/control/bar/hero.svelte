<script lang="ts">
  import { TooltipProvider } from '@slink/ui/components/tooltip';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Surface } from '../surface';
  import { hero } from './surfaces';

  interface Props {
    label: string;
    children: Snippet;
  }

  let { label, children }: Props = $props();

  use.provide(Surface, hero);
</script>

<TooltipProvider delayDuration={300}>
  <div class="flex items-center gap-3" role="toolbar" aria-label={label}>
    {@render children()}
  </div>
</TooltipProvider>
