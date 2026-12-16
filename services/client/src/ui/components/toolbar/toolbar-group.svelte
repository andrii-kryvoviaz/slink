<script lang="ts">
  import type { Snippet } from 'svelte';

  import { provide, use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Toolbar } from './context';
  import { toolbarGroupVariants } from './toolbar.theme';

  interface Props {
    class?: string;
    children: Snippet;
  }

  let { class: className, children }: Props = $props();

  const parent = use(Toolbar, { optional: true });
  const surface = $derived(parent?.surface ?? 'floating');

  provide(Toolbar, {
    get tone() {
      return parent?.tone ?? 'dark';
    },
    get surface() {
      return surface;
    },
    get withinRoot() {
      return parent?.withinRoot ?? false;
    },
  });
</script>

<div class={cn(toolbarGroupVariants({ surface }), className)}>
  {@render children()}
</div>
