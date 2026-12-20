<script lang="ts">
  import { Listing } from '@slink/feeds/core/context';
  import type { Snippet } from 'svelte';

  import type { ViewMode } from '@slink/lib/settings';
  import { use } from '@slink/lib/state';
  import { watch } from '@slink/lib/state/core/watch.svelte';

  import { Current, Layout } from './state.svelte';
  import { type Variants, variants } from './variants';

  interface Props {
    mode: ViewMode;
    spacing?: Variants['spacing'];
    children: Snippet;
  }

  let { mode, spacing, children }: Props = $props();

  const { feed } = use(Listing);
  const layout = use(Layout, () => mode);
  use.provide(Current, layout);

  watch(
    () => layout.paged,
    () => void feed.page(1),
    { lazy: true },
  );
</script>

<div class={variants({ spacing })}>
  {@render children()}
</div>
