<script lang="ts">
  import { BatchActionConfirmation } from '@slink/feature/Image';
  import { Batch } from '@slink/feature/Image/History/Batch.svelte';
  import { Button } from '@slink/ui/components/button';
  import { Overlay } from '@slink/ui/components/popover';
  import { Switch } from '@slink/ui/components/switch';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  const batch = use(Batch);
  let preserveOnDisk = $state(false);
</script>

<Overlay
  variant="floating"
  rounded="xl"
  contentProps={{ align: 'center', side: 'top', sideOffset: 8 }}
>
  {#snippet trigger()}
    <Button
      variant="danger"
      size="sm"
      rounded="full"
      class="gap-1.5"
      disabled={batch.pending}
    >
      <Icon icon="heroicons:trash" class="w-4 h-4" />
      <span class="hidden sm:inline">Delete</span>
    </Button>
  {/snippet}
  {#snippet children({ close })}
    <BatchActionConfirmation
      count={batch.selectedItemCount}
      icon="ph:images"
      variant="danger"
      loading={batch.pending}
      confirmVariant="danger"
      onConfirm={() => batch.remove(preserveOnDisk)}
      onCancel={close}
    >
      {#snippet title()}Delete{/snippet}
      {#snippet description()}This action cannot be undone{/snippet}
      {#snippet confirmText()}Delete {batch.selectedItemCount === 1
          ? 'Image'
          : 'Images'}{/snippet}
      <div class="bg-muted/50 rounded-xl p-4 border border-border/50">
        <label class="flex items-center justify-between cursor-pointer">
          <div class="flex items-center gap-3">
            <div>
              <span class="text-sm font-medium text-foreground">
                Remove from storage
              </span>
              <p class="text-xs text-foreground-muted">
                Permanently delete the files from storage
              </p>
            </div>
          </div>
          <Switch
            checked={!preserveOnDisk}
            onCheckedChange={(checked) => (preserveOnDisk = !checked)}
            disabled={batch.pending}
          />
        </label>
      </div>
    </BatchActionConfirmation>
  {/snippet}
</Overlay>
