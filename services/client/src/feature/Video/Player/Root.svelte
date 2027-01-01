<script lang="ts">
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { Frame } from './Frame.svelte';
  import { type Input, Playback } from './Playback.svelte';
  import { playerTheme } from './VideoPlayer.theme';

  type Props = Input & { ratio: number; children: Snippet };

  let { src, duration, ratio, children }: Props = $props();

  const playback = use(Playback, {
    get src() {
      return src;
    },
    get duration() {
      return duration;
    },
  });
  const frame = use(Frame, playback);
  const theme = $derived(
    playerTheme({ fullscreen: frame.fullscreen, idle: frame.idle }),
  );
</script>

<svelte:document bind:fullscreenElement={frame.active} />

<div
  bind:this={frame.container}
  {@attach frame.activity}
  class={theme.frame()}
  style:--ratio={ratio}
>
  {@render children()}
</div>
