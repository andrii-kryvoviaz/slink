<script lang="ts">
  import { use } from '@slink/lib/state';

  import Action from './Action.svelte';
  import { Frame } from './Frame.svelte';
  import Glyph from './Glyph.svelte';

  const frame = use(Frame);
</script>

{#if frame.expandable}
  <Action class="ml-auto" onclick={frame.toggle}>
    {#if frame.fullscreen}
      <Glyph icon="ph:corners-in">Exit fullscreen</Glyph>
    {:else}
      <Glyph icon="ph:corners-out">Enter fullscreen</Glyph>
    {/if}
  </Action>
{/if}
