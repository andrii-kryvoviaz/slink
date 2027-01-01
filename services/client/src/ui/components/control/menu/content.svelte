<script lang="ts">
  import { DropdownSimpleGroup } from '@slink/ui/components/dropdown-simple';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import type { Place } from '../panels.svelte';
  import { Surface } from '../surface';
  import Item from './item.svelte';

  interface Props {
    place: Place;
    children: Snippet;
  }

  let { place, children }: Props = $props();

  use.provide(Surface, {
    Item,
    labelled: true,
    icon: () => 'h-4 w-4',
    count: () => 'hidden',
    get place() {
      return place;
    },
  });
</script>

<DropdownSimpleGroup>
  {@render children()}
</DropdownSimpleGroup>
