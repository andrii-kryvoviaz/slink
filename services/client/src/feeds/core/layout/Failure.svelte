<script lang="ts">
  import { Listing } from '@slink/feeds/core/context';
  import { Button } from '@slink/ui/components/button';

  import { use } from '@slink/lib/state/use';

  const { feed } = use(Listing);
</script>

<div class="flex items-center justify-center gap-3 py-4">
  <p role="alert" class="text-sm text-foreground-muted">Could not load items</p>
  <Button onclick={feed.retry}>Retry</Button>
</div>
