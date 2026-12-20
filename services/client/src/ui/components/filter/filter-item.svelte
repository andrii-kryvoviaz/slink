<script lang="ts">
  import { Command as CommandPrimitive } from 'bits-ui';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Container } from './context.svelte';
  import { filterItemVariants } from './filter.theme';

  interface Props {
    value: string;
    onSelect?: () => void;
    disabled?: boolean;
    keywords?: string[];
    class?: string;
    children?: Snippet;
  }

  let {
    value,
    onSelect,
    disabled = false,
    keywords,
    class: className,
    children,
  }: Props = $props();

  const scope = use(Container);
</script>

<CommandPrimitive.Item
  {value}
  {onSelect}
  {disabled}
  {keywords}
  class={cn(filterItemVariants({ variant: scope.variant }), className)}
>
  {@render children?.()}
</CommandPrimitive.Item>
