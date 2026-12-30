<script lang="ts">
  import type { Clip } from '../clip';
  import { playerTheme } from './VideoPlayer.theme';
  import * as Player from './index';

  let { poster, ...rest }: Clip = $props();

  const theme = playerTheme();
</script>

<Player.Root {...rest}>
  <Player.Screen {poster}>
    <Player.Start />
    <Player.Controls>
      <Player.Seek />
      <div class={theme.row()}>
        <Player.Play />
        <Player.Volume />
        <Player.Time />
        <Player.Fullscreen />
      </div>
    </Player.Controls>
  </Player.Screen>
  <Player.Notice />
</Player.Root>
