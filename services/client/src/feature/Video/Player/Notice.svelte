<script lang="ts">
  import { Button } from '@slink/ui/components/button';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { type Obstacle, Playback } from './Playback.svelte';
  import { playerTheme } from './VideoPlayer.theme';

  const playback = use(Playback);
  const theme = playerTheme();
  const notices: Record<Obstacle, Snippet> = { unsupported, unavailable };
</script>

{#snippet unsupported()}
  <p class="text-sm">This video can't be played in your browser.</p>
  <Button href={playback.src} download variant="glass-dark">
    Download original
  </Button>
{/snippet}

{#snippet unavailable()}
  <p class="text-sm">This video is no longer available.</p>
{/snippet}

{#if playback.obstacle}
  <div role="alert" class={theme.notice()}>
    {@render notices[playback.obstacle]()}
  </div>
{/if}
