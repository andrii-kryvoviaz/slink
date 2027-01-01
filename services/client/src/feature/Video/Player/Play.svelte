<script lang="ts">
  import { use } from '@slink/lib/state';

  import Action from './Action.svelte';
  import Glyph from './Glyph.svelte';
  import { Playback } from './Playback.svelte';

  const playback = use(Playback);

  const focus = (element: HTMLElement): void => {
    element.focus({ preventScroll: true });
  };
</script>

<Action {@attach focus} onclick={playback.toggle}>
  {#if playback.paused}
    <Glyph icon="ph:play-fill">Play</Glyph>
  {:else}
    <Glyph icon="ph:pause-fill">Pause</Glyph>
  {/if}
</Action>
