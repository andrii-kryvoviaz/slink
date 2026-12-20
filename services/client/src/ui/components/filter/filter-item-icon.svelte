<script lang="ts">
  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui/index.js';

  import { Container } from './context.svelte';
  import { filterItemIconVariants } from './filter.theme';

  interface Props {
    icon: string;
    class?: string;
  }

  let { icon, class: className }: Props = $props();

  const scope = use(Container);
</script>

<Icon
  {icon}
  class={cn(filterItemIconVariants({ variant: scope.variant }), className)}
/>
