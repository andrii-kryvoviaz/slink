<script lang="ts">
  import { Button } from '@slink/ui/components/button';
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';

  import { use } from '../context';

  interface Props {
    class?: string;
    children?: Snippet;
  }

  let { class: className = 'mt-8', children }: Props = $props();

  const { feed } = use();
</script>

<div class="flex justify-center">
  <Button
    size="sm"
    class={className}
    loading={feed.status.loading}
    onclick={feed.next}
    variant="modern"
    rounded="full"
  >
    {#if children}{@render children()}{:else}Load More{/if}
    {#snippet leftIcon()}
      <Icon icon="teenyicons:refresh-solid" class="h-2 w-2" />
    {/snippet}
    {#snippet loadingIcon()}
      <Icon icon="teenyicons:refresh-solid" class="h-2 w-2 animate-spin" />
    {/snippet}
  </Button>
</div>
