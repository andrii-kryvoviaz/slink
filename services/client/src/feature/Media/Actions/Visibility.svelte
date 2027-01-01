<script lang="ts">
  import * as Control from '@slink/ui/components/control';

  import { use } from '@slink/lib/state';

  import { State } from './State.svelte';

  const actions = use(State);

  const label = $derived.by(() => {
    if (actions.item.isPublic) return 'Make private';
    return 'Make public';
  });
</script>

{#if actions.visibilityAllowed}
  <Control.Item {label} action={actions.toggle} pressed={actions.item.isPublic}>
    {#if actions.item.isPublic}
      <Control.Icon name="lucide:eye" />
    {:else}
      <Control.Icon name="lucide:eye-off" />
    {/if}
  </Control.Item>
{/if}
