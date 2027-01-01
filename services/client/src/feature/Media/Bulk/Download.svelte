<script lang="ts">
  import { Button } from '@slink/ui/components/button';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  import { Batch } from './Batch.svelte';

  const batch = use(Batch);
</script>

<Button
  variant="ghost"
  size="sm"
  rounded="full"
  class="gap-1.5"
  disabled={batch.pending}
  onclick={batch.download}
>
  <Icon icon="lucide:download" class="w-4 h-4" />
  <span class="hidden sm:inline">Download</span>
</Button>
