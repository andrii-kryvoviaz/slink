<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui';

  import { Current, Surface } from './surface';

  let { children }: { children: Snippet } = $props();

  const surface = use(Surface);
  const item = use(Current);
</script>

<span
  class={cn(
    'text-xs font-medium tabular-nums leading-none transition-colors duration-200',
    surface.count?.(item),
  )}
>
  {@render children()}
</span>
