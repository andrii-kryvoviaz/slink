<script lang="ts">
  import { Slider } from '@slink/ui/components/slider';

  import { use } from '@slink/lib/state';

  import Action from './Action.svelte';
  import Glyph from './Glyph.svelte';
  import { Playback } from './Playback.svelte';
  import { playerTheme } from './VideoPlayer.theme';

  const percent = 100;

  const playback = use(Playback);
  const theme = playerTheme();
</script>

<div class={theme.volume()}>
  <Action onclick={playback.toggleMute}>
    {#if playback.muted}
      <Glyph icon="ph:speaker-slash-fill">Unmute</Glyph>
    {:else}
      <Glyph icon="ph:speaker-high-fill">Mute</Glyph>
    {/if}
  </Action>
  {#if playback.adjustable}
    <Slider
      class={theme.level()}
      label="Volume"
      value={Math.round(playback.volume * percent)}
      max={percent}
      step={5}
      onValueChange={(level) => playback.setVolume(level / percent)}
    />
  {/if}
</div>
