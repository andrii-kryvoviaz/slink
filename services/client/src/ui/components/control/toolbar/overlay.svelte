<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui';

  import { Surface } from '../surface';
  import { overlay } from './surfaces';

  interface Props {
    class?: string;
    children: Snippet;
  }

  let { class: className, children }: Props = $props();

  use.provide(Surface, overlay);
</script>

<div class={cn('flex items-center gap-1.5', className)}>
  {@render children()}
</div>
