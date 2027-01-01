<script lang="ts">
  import * as DropdownMenu from '@slink/ui/components/dropdown-menu/index.js';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Panels } from './panels.svelte';
  import { type Scheme, Surface } from './surface';

  interface Props {
    label: string;
    disabled?: boolean;
    children: Snippet<[Scheme]>;
  }

  let { label, disabled = false, children }: Props = $props();

  const surface = use(Surface);
  const panels = use(Panels);

  let open = $state(false);

  const show = (next: boolean) => {
    if (next) panels.close();
    open = next;
  };
</script>

{#if surface.Caret}
  <DropdownMenu.Root bind:open={() => open, show}>
    <DropdownMenu.Trigger {disabled}>
      {#snippet child({ props })}
        <surface.Caret
          attributes={{ ...props, disabled, 'aria-label': label }}
        />
      {/snippet}
    </DropdownMenu.Trigger>
    {@render children(surface.scheme ?? 'default')}
  </DropdownMenu.Root>
{/if}
