<script lang="ts">
  import * as Card from '@slink/ui/components/card';
  import type { Snippet } from 'svelte';

  import type { UploadItem } from '@slink/lib/services/ChunkedUpload';
  import { use } from '@slink/lib/state';

  import { Progress } from './context.svelte';

  interface Props {
    items: UploadItem[];
    class?: string;
    children: Snippet;
  }

  let { items, class: className, children }: Props = $props();
  use(Progress, () => items);
</script>

<Card.Root fadeIn class={className}>
  {@render children()}
</Card.Root>
