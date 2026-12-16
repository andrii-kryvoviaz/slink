<script lang="ts">
  import { Loader } from '@slink/feature/Layout';
  import { SettingItem } from '@slink/feature/Settings';
  import { Button } from '@slink/ui/components/button';
  import { onDestroy } from 'svelte';

  import Icon from '@iconify/svelte';

  import { Save } from '@slink/lib/state/SettingsPage.svelte';
  import { use } from '@slink/lib/state/use';

  let showConfirmation = $state(false);
  const settings = use(Save);
  const clearing = settings.clear;
  let live = true;
  onDestroy(() => {
    live = false;
  });
  const handleClearCache = async () => {
    try {
      await clearing();
    } catch {
    } finally {
      if (live && clearing.active) showConfirmation = false;
    }
  };
</script>

<section class="space-y-1">
  <div class="flex items-center justify-between gap-4 pb-3">
    <div>
      <h2
        class="text-sm font-medium text-foreground-muted uppercase tracking-wider"
      >
        Cache Management
      </h2>
    </div>
  </div>

  <div
    class="divide-y divide-muted rounded-xl bg-muted-soft/50 dark:bg-muted-soft/30 border border-muted overflow-hidden"
  >
    <SettingItem>
      {#snippet label()}
        Image Cache
      {/snippet}
      {#snippet hint()}
        Cached files store transformed versions of images (resized, cropped,
        format converted) to improve performance. Clearing the cache will
        regenerate files on next request.
      {/snippet}
      <div class="flex items-center gap-3">
        {#if showConfirmation}
          <Button
            variant="ghost"
            size="sm"
            rounded="full"
            onclick={() => (showConfirmation = false)}
            disabled={clearing.pending}
          >
            Cancel
          </Button>
          <Button
            variant="soft-red"
            size="sm"
            rounded="full"
            onclick={handleClearCache}
            disabled={clearing.pending}
          >
            {#if clearing.pending}
              <Icon
                icon="ph:circle-notch-duotone"
                class="w-4 h-4 mr-2 animate-spin"
              />
              Clearing...
            {:else}
              <Icon icon="ph:check-duotone" class="w-4 h-4 mr-2" />
              Confirm
            {/if}
          </Button>
        {:else}
          <Button
            variant="soft-red"
            size="sm"
            rounded="full"
            onclick={() => (showConfirmation = true)}
            disabled={clearing.pending}
          >
            <Icon icon="ph:trash-duotone" class="w-4 h-4 mr-2" />
            Clear Cache
          </Button>
        {/if}
      </div>
    </SettingItem>
  </div>

  <div class="flex items-center justify-end gap-3 pt-4">
    {#if clearing.pending}
      <div class="flex items-center gap-2 text-sm text-foreground-muted">
        <Loader variant="minimal" size="xs" />
        <span>Clearing cache...</span>
      </div>
    {/if}
  </div>
</section>
