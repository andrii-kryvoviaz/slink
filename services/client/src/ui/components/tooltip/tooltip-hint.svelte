<script lang="ts" module>
  import type { TooltipSize, TooltipVariant } from './tooltip.theme.js';

  export interface TooltipLook {
    variant?: TooltipVariant;
    size?: TooltipSize;
    side?: 'top' | 'right' | 'bottom' | 'left';
    sideOffset?: number;
    collisionPadding?: number;
    disabled?: boolean;
  }

  export interface Hinted {
    tooltip?: string;
    tooltipProps?: TooltipLook;
  }
</script>

<script lang="ts">
  import type { Snippet } from 'svelte';

  import Tooltip from './tooltip.svelte';

  interface Props {
    text?: string;
    look?: TooltipLook;
    id?: string | null;
    children: Snippet<[Record<string, unknown>]>;
  }

  let { text, look = {}, id, children }: Props = $props();

  const style = $derived.by(() => {
    const { disabled: _, ...style } = look;
    return style;
  });
</script>

{#if text}
  <Tooltip {...style} triggerProps={{ id, disabled: look.disabled }}>
    {#snippet triggerChild({ props })}
      {@render children({ 'aria-label': text, ...props })}
    {/snippet}
    {text}
  </Tooltip>
{:else}
  {@render children({})}
{/if}
