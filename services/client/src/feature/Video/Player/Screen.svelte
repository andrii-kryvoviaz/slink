<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import type { Poster } from '../clip';
  import { Posters } from '../posters.svelte';
  import { Frame } from './Frame.svelte';
  import { Playback } from './Playback.svelte';
  import { playerTheme } from './VideoPlayer.theme';

  let { poster, children }: { poster: Poster; children: Snippet } = $props();

  const playback = use(Playback);
  const frame = use(Frame);
  const still = use(Posters).wait(() => poster);
  const theme = $derived(playerTheme({ fullscreen: frame.fullscreen }));
</script>

{#snippet cover()}
  {#if still.pending}
    <div role="img" aria-label="Preview pending" class={theme.blank()}></div>
  {:else if still.src}
    <img src={still.src} alt="" class={theme.still()} />
  {:else}
    <div class={theme.blank()}></div>
  {/if}
{/snippet}

<div class={theme.screen()}>
  {#if playback.obstacle}
    {@render cover()}
  {:else}
    <video
      bind:this={playback.video}
      bind:paused={playback.paused}
      bind:currentTime={playback.current}
      bind:duration={playback.duration}
      bind:volume={playback.volume}
      bind:muted={playback.muted}
      src={playback.source}
      poster={still.src}
      preload="none"
      playsinline
      class={theme.picture()}
      onloadedmetadata={playback.ready}
      onemptied={playback.sync}
      onerror={playback.fail}
    ></video>
    {#if !playback.started}
      {@render cover()}
    {/if}
  {/if}
  {@render children()}
</div>
