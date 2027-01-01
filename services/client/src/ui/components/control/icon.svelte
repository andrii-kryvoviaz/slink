<script lang="ts">
  import { Loader } from '@slink/feature/Layout';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui';

  import { Current, Surface } from './surface';

  let { name }: { name: string } = $props();

  const surface = use(Surface);
  const item = use(Current);

  const style = $derived(surface.icon(item));
</script>

{#if item.pending && surface.spinner}
  <div class={cn(style, 'flex items-center justify-center')}>
    <Loader variant="minimal" size="xs" />
  </div>
{:else if item.done}
  <Icon icon="lucide:check" class={style} />
{:else}
  <Icon icon={name} class={style} />
{/if}
