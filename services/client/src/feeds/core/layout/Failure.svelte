<script lang="ts">
  import { Button } from '@slink/ui/components/button';

  import { use } from '../context';

  const { feed } = use();
</script>

<div class="flex items-center justify-center gap-3 py-4">
  <p role="alert" class="text-sm text-foreground-muted">Could not load items</p>
  <Button onclick={feed.retry}>Retry</Button>
</div>
