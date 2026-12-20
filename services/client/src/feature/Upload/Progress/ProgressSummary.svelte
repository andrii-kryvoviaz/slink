<script lang="ts">
  import { use } from '@slink/lib/state';

  import { Progress } from './context.svelte';

  const progress = use(Progress);
</script>

<p class="text-sm text-foreground-muted">
  <span>{progress.completedCount} of {progress.totalCount} files uploaded</span>
  {#if progress.hasErrors}
    <span>• {progress.failedCount} failed</span>
  {/if}
</p>
