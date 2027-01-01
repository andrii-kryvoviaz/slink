<script lang="ts">
  import { use } from '@slink/lib/state';

  import { formatDuration } from '@slink/utils/time/duration';

  import { Playback } from './Playback.svelte';
  import { playerTheme } from './VideoPlayer.theme';

  const playback = use(Playback);
  const theme = playerTheme();
</script>

<div class={theme.time()}>
  <span>{formatDuration(playback.current)}</span>
  <span class={theme.rest()} aria-hidden="true">/</span>
  <span class={theme.rest()}>{formatDuration(playback.duration)}</span>
</div>
