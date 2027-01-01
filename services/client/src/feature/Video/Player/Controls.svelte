<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Frame } from './Frame.svelte';
  import { Playback } from './Playback.svelte';
  import { playerTheme } from './VideoPlayer.theme';

  interface Props {
    children: Snippet;
  }

  let { children }: Props = $props();

  const playback = use(Playback);
  const frame = use(Frame);
  const theme = $derived(playerTheme({ idle: frame.idle }));
</script>

{#if playback.started && !playback.obstacle}
  <div class={theme.controls()}>
    <div class={theme.rows()} data-gestures="off">
      {@render children()}
    </div>
  </div>
{/if}
