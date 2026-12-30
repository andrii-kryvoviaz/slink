<script lang="ts">
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';

  import { playerTheme } from './VideoPlayer.theme';

  let { icon, children }: { icon: string; children: Snippet } = $props();

  const theme = playerTheme();
</script>

<Icon {icon} class={theme.icon()} />
<span class="sr-only">{@render children()}</span>
