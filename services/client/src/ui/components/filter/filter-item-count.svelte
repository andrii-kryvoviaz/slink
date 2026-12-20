<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Container } from './context.svelte';
  import { filterItemCountVariants } from './filter.theme';

  interface Props {
    class?: string;
    children?: Snippet;
  }

  let { class: className, children }: Props = $props();

  const scope = use(Container);
</script>

<span
  class={cn(filterItemCountVariants({ variant: scope.variant }), className)}
>
  {@render children?.()}
</span>
