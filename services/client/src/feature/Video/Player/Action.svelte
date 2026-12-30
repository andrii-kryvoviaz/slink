<script lang="ts">
  import { Button } from '@slink/ui/components/button';
  import type { ComponentProps } from 'svelte';

  import { playerTheme } from './VideoPlayer.theme';

  type Props = ComponentProps<typeof Button> & { class?: string };

  let { class: className, ...rest }: Props = $props();

  const theme = playerTheme();
</script>

<Button
  size="icon"
  variant="invisible"
  rounded="full"
  padding="none"
  class={theme.button({ class: className })}
  {...rest}
/>
