<script lang="ts">
  import { Slider } from '@slink/ui/components/slider';

  import { use } from '@slink/lib/state';

  import { Playback } from './Playback.svelte';
  import { playerTheme } from './VideoPlayer.theme';

  const playback = use(Playback);
  const theme = playerTheme();
</script>

<Slider
  class={theme.seek()}
  label="Seek"
  value={Math.floor(playback.current)}
  max={Math.floor(playback.duration)}
  step={1}
  onValueChange={playback.seek}
/>
