<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Surface } from './surface';

  let { children }: { children: Snippet } = $props();

  const { group } = use(Surface);
  if (group) use.provide(Surface, group.surface);
</script>

{#if group}
  <group.Frame class={group.class}>
    {@render children()}
  </group.Frame>
{:else}
  {@render children()}
{/if}
