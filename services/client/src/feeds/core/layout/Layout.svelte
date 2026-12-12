<script lang="ts">
  import { watch } from 'runed';
  import type { Snippet } from 'svelte';

  import type { ViewMode } from '@slink/lib/settings';

  import { use } from '../context';
  import { LayoutState, provide } from './state.svelte';
  import { type Variants, variants } from './variants';

  interface Props {
    mode: ViewMode;
    spacing?: Variants['spacing'];
    children: Snippet;
  }

  let { mode, spacing, children }: Props = $props();

  const { feed } = use();
  const layout = provide(new LayoutState(() => mode));

  watch(
    () => layout.paged,
    () => void feed.page(1),
    { lazy: true },
  );
</script>

<div class={variants({ spacing })}>
  {@render children()}
</div>
