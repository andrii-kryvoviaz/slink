<script lang="ts">
  import * as Card from '@slink/ui/components/card';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';
  import type { Item } from '@slink/lib/state/upload/Item.svelte';

  import { Progress } from './context.svelte';

  interface Props {
    items: Item[];
    class?: string;
    children: Snippet;
  }

  let { items, class: className, children }: Props = $props();
  use(Progress, () => items);
</script>

<Card.Root fadeIn class={className}>
  {@render children()}
</Card.Root>
