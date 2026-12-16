<script lang="ts">
  import * as Card from '@slink/ui/components/card';
  import type { Snippet } from 'svelte';

  import type { UploadItem } from '@slink/lib/services/ChunkedUpload';
  import { provide } from '@slink/lib/state';

  import { Progress } from './context.svelte';

  interface Props {
    items: UploadItem[];
    class?: string;
    children: Snippet;
  }

  let { items, class: className, children }: Props = $props();
  const progress = new Progress(() => items);
  provide(Progress, progress);
</script>

<Card.Root fadeIn class={className}>
  {@render children()}
</Card.Root>
