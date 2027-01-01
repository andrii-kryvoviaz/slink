<script lang="ts">
  import * as Control from '@slink/ui/components/control';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import Panels from './Panels.svelte';
  import { type Input, State } from './State.svelte';

  type Props = Input & { children: Snippet };

  let { item, children }: Props = $props();

  const actions = use(State, {
    get item() {
      return item;
    },
  });
</script>

<Control.Root drivers={{ delete: actions.removal }}>
  {@render children()}
  <Panels />
</Control.Root>
