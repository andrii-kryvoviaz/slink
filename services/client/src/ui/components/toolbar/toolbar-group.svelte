<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Toolbar } from './context';
  import { toolbarGroupVariants } from './toolbar.theme';

  interface Props {
    class?: string;
    children: Snippet;
  }

  let { class: className, children }: Props = $props();

  const parent = use(Toolbar);
  const surface = $derived(parent.surface);

  use.provide(Toolbar, {
    get tone() {
      return parent.tone;
    },
    get surface() {
      return surface;
    },
    get withinRoot() {
      return parent.withinRoot;
    },
    shape: 'segment',
  });
</script>

<div class={cn(toolbarGroupVariants({ surface }), className)}>
  {@render children()}
</div>
