<script lang="ts">
  import { Listing } from '@slink/feeds/core/context';
  import { watch } from 'runed';
  import type { Snippet } from 'svelte';

  import type { ViewMode } from '@slink/lib/settings';
  import { provide, use } from '@slink/lib/state/use';

  import { Layout } from './state.svelte';
  import { type Variants, variants } from './variants';

  interface Props {
    mode: ViewMode;
    spacing?: Variants['spacing'];
    children: Snippet;
  }

  let { mode, spacing, children }: Props = $props();

  const { feed } = use(Listing);
  const layout = new Layout(() => mode);

  watch(
    () => layout.paged,
    () => void feed.page(1),
    { lazy: true },
  );
  provide(Layout, layout);
</script>

<div class={variants({ spacing })}>
  {@render children()}
</div>
