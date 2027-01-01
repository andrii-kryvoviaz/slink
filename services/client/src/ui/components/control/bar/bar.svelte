<script lang="ts">
  import { ButtonGroup } from '@slink/ui/components/button-group';
  import { TooltipProvider } from '@slink/ui/components/tooltip';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Surface } from '../surface';
  import { bar } from './surfaces';

  interface Props {
    label: string;
    children: Snippet;
  }

  let { label, children }: Props = $props();

  use.provide(Surface, bar);
</script>

<TooltipProvider delayDuration={300}>
  <ButtonGroup
    variant="glass"
    size="md"
    gap="xs"
    padding="sm"
    class="rounded-full"
    role="toolbar"
    aria-label={label}
  >
    {@render children()}
  </ButtonGroup>
</TooltipProvider>
