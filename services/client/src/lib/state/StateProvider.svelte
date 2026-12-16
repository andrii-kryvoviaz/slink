<script lang="ts">
  import { type Snippet, onDestroy, untrack } from 'svelte';

  import { browser } from '$app/env';
  import { beforeNavigate } from '$app/navigation';

  import { before } from '@slink/lib/routing/refresh';

  import { Scope, type Slices, current, present, provide } from './scope';

  let {
    slices,
    children,
  }: {
    slices?: Slices;
    children: Snippet;
  } = $props();

  const scope = untrack(
    () =>
      new Scope(
        slices ?? {},
        present() ? current() : undefined,
        (create) => {
          if (!browser) {
            create();
            return;
          }
          const dispose = $effect.root(() => untrack(create));
          scope.close(dispose);
        },
        before,
      ),
  );

  provide(scope);
  beforeNavigate(() => scope.advance());
  onDestroy(() => scope.dispose());
</script>

{@render children()}
