<script lang="ts">
  import { Button } from '@slink/ui/components/button';
  import { Switch } from '@slink/ui/components/switch';

  import { plural } from '#lib/utils/i18n/index.js';
  import Icon from '@iconify/svelte';

  import type { CollectionItem } from '@slink/api/Response';

  interface Props {
    collection: CollectionItem['collection'];
    loading: boolean;
    deleteImages: boolean;
    onConfirm: () => void;
    onCancel: () => void;
    onDeleteImagesChange: (checked: boolean) => void;
  }

  let {
    collection,
    loading,
    deleteImages,
    onConfirm,
    onCancel,
    onDeleteImagesChange,
  }: Props = $props();

  const hasImages = $derived(collection.itemCount > 0);
</script>

<div class="w-full max-w-sm p-2 space-y-4">
  <div class="flex items-center gap-3">
    <div
      class="flex h-10 w-10 items-center justify-center rounded-full bg-danger/12 border border-danger-border/40 dark:border-danger-border/12 shadow-sm shrink-0"
    >
      <Icon icon="ph:folder-simple" class="h-5 w-5 text-danger" />
    </div>
    <div>
      <h3 class="text-sm font-semibold text-foreground">Delete Collection</h3>
      <p class="text-xs text-foreground-muted">
        Collection and its settings will be permanently removed
      </p>
    </div>
  </div>

  {#if hasImages}
    <div class="bg-muted/60 rounded-xl p-4 border border-border/50">
      <label class="flex items-center gap-3 justify-between cursor-pointer">
        <div class="flex items-center gap-3">
          <div>
            <span class="text-sm font-medium text-foreground">
              Also delete images
            </span>
            <p class="text-xs text-foreground-muted">
              {plural(collection.itemCount, [
                'Delete # image in this collection',
                'Delete all # images in this collection',
              ])}
            </p>
          </div>
        </div>
        <Switch
          checked={deleteImages}
          onCheckedChange={onDeleteImagesChange}
          disabled={loading}
        />
      </label>
    </div>
  {/if}

  <div class="flex gap-3 pt-2">
    <Button
      variant="glass"
      rounded="full"
      size="sm"
      onclick={onCancel}
      class="flex-1"
      disabled={loading}
    >
      Cancel
    </Button>
    <Button
      variant="danger"
      rounded="full"
      size="sm"
      onclick={onConfirm}
      justify="center"
      class="flex-1 font-medium shadow-lg hover:shadow-xl transition-all duration-200"
      {loading}
    >
      {#snippet leftIcon()}
        <Icon icon="heroicons:trash" class="h-4 w-4" />
      {/snippet}
      Delete
    </Button>
  </div>
</div>
