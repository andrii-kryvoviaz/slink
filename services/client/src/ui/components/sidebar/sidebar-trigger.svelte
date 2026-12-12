<script lang="ts">
  import PanelLeftIcon from '@lucide/svelte/icons/panel-left';
  import {
    Button,
    type ButtonAttributes,
  } from '@slink/ui/components/button/index.js';

  import { cn } from '@slink/utils/ui/index.js';

  import { useSidebar } from './context.svelte.js';

  let {
    ref = $bindable(null),
    class: className,
    onclick,
    ...restProps
  }: ButtonAttributes = $props();

  const sidebar = useSidebar();
</script>

<Button
  bind:ref
  data-sidebar="trigger"
  data-slot="sidebar-trigger"
  variant="ghost"
  size="icon"
  class={cn('size-7', className)}
  type="button"
  onclick={(e) => {
    onclick?.(e);
    sidebar.toggle();
  }}
  {...restProps}
>
  <PanelLeftIcon />
  <span class="sr-only">Toggle Sidebar</span>
</Button>
