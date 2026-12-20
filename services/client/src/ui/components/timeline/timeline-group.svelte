<script lang="ts">
  import type { Snippet } from 'svelte';

  import { cn } from '#lib/utils/ui/index.js';

  import { timeline } from './timeline.theme';

  interface Props {
    class?: string;
    label?: Snippet;
    children: Snippet;
  }

  let { class: className, label, children }: Props = $props();

  const theme = timeline();
</script>

<div data-label={!!label} class={cn(theme.group(), className)}>
  {#if label}<div class={theme.label()}>{@render label()}</div>{/if}
  {@render children()}
</div>
