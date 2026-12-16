<script lang="ts">
  import { Separator as SeparatorPrimitive } from 'bits-ui';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Toolbar } from './context';
  import { toolbarSeparatorVariants } from './toolbar.theme';

  let { class: className, ...restProps }: SeparatorPrimitive.RootProps =
    $props();

  const context = use(Toolbar, { optional: true });
</script>

<SeparatorPrimitive.Root
  orientation="vertical"
  decorative
  class={cn(
    toolbarSeparatorVariants({ tone: context?.tone ?? 'dark' }),
    className,
  )}
  {...restProps}
/>
