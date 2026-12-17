<script lang="ts">
  import { Toolbar as ToolbarPrimitive } from 'bits-ui';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Toolbar, type ToolbarTone } from './context';
  import { toolbarVariants } from './toolbar.theme';

  interface Props extends ToolbarPrimitive.RootProps {
    tone?: ToolbarTone;
  }

  let {
    tone = 'dark',
    class: className,
    children,
    ...restProps
  }: Props = $props();

  use.provide(Toolbar, {
    get tone() {
      return tone;
    },
    surface: 'toolbar',
    withinRoot: true,
    shape: 'segment',
  });
</script>

<ToolbarPrimitive.Root
  class={cn(toolbarVariants({ tone }), className)}
  {...restProps}
>
  {@render children?.()}
</ToolbarPrimitive.Root>
