<script lang="ts">
  import { Progress as Primitive } from '@slink/ui/components/progress';

  import { use } from '@slink/lib/state';

  import { Progress } from './context.svelte';

  interface Props {
    value?: number;
    variant?: 'inline' | 'edge';
  }

  let { value, variant = 'inline' }: Props = $props();

  const progress = use(Progress);

  let resolvedValue = $derived(value ?? progress.overallProgress);
</script>

{#if variant === 'edge'}
  <Primitive
    value={resolvedValue}
    variant="subtle"
    size="sm"
    class="absolute inset-x-0 bottom-0 h-1 w-full rounded-none"
  />
{:else}
  <Primitive value={resolvedValue} variant="subtle" size="md" />
{/if}
