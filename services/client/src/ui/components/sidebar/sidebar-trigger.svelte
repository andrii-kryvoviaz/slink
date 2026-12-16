<script lang="ts">
  import PanelLeftIcon from '@lucide/svelte/icons/panel-left';
  import {
    Button,
    type ButtonAttributes,
  } from '@slink/ui/components/button/index.js';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Sidebar } from './context.svelte.js';

  let {
    ref = $bindable(null),
    class: className,
    onclick,
    ...restProps
  }: ButtonAttributes = $props();

  const current = use(Sidebar);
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
    current.toggle();
  }}
  {...restProps}
>
  <PanelLeftIcon />
  <span class="sr-only">Toggle Sidebar</span>
</Button>
