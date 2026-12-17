<script lang="ts" generics="Tokens extends Slices">
  import { type Snippet, onDestroy, untrack } from 'svelte';

  import { browser } from '$app/env';
  import { beforeNavigate } from '$app/navigation';

  import { before } from '@slink/lib/routing/refresh';

  import {
    type Input,
    Scope,
    type Slices,
    current,
    present,
    provide,
  } from './scope';

  type Props = {
    slices?: Tokens;
    children: Snippet;
  } & (Record<never, never> extends Input<Tokens>
    ? { input?: Input<Tokens> }
    : { input: Input<Tokens> });

  let { slices, input, children }: Props = $props();

  const scope = untrack(
    () =>
      new Scope(
        slices ?? {},
        input ?? {},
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
