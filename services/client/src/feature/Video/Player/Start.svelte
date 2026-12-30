<script lang="ts">
  import { Button } from '@slink/ui/components/button';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  import { formatDuration } from '@slink/utils/time/duration';

  import { Playback } from './Playback.svelte';
  import { playerTheme } from './VideoPlayer.theme';

  const playback = use(Playback);
  const theme = playerTheme();
</script>

{#if !playback.started && !playback.obstacle}
  <div class={theme.start()}>
    <Button
      variant="glass-dark"
      size="lg"
      rounded="full"
      class="bg-scrim/60 hover:bg-scrim/75"
      onclick={playback.start}
    >
      <Icon icon="ph:play-fill" />
      <span>Play</span>
    </Button>
    <span class={theme.length()}>{formatDuration(playback.duration)}</span>
  </div>
{/if}
