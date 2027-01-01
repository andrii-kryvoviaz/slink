<script lang="ts">
  import { Button } from '@slink/ui/components/button';
  import { Switch } from '@slink/ui/components/switch';

  import Icon from '@iconify/svelte';

  import type { Confirm } from '@slink/lib/state/core/confirm.svelte';

  import { cn } from '@slink/utils/ui';

  interface Props {
    confirm: Confirm<boolean>;
    class?: string;
  }

  let { confirm, class: className }: Props = $props();
</script>

<div class={cn('space-y-4', className)}>
  <div class="flex items-center gap-3">
    <div
      class="flex h-10 w-10 items-center justify-center rounded-full bg-danger/15 border border-danger-border/40 dark:border-danger-border/12 shadow-sm flex-shrink-0"
    >
      <Icon icon="ph:image" class="h-5 w-5 text-danger" />
    </div>
    <div>
      <h3 class="text-sm font-semibold text-foreground">Delete Media</h3>
      <p class="text-xs text-foreground-muted">
        Media record will be permanently removed
      </p>
    </div>
  </div>

  <div class="bg-muted/50 rounded-xl p-4 border border-border/50">
    <label class="flex items-center gap-3 justify-between cursor-pointer">
      <div class="flex items-center gap-3">
        <div>
          <span class="text-sm font-medium text-foreground">
            Remove from storage
          </span>
          <p class="text-xs text-foreground-muted">
            Permanently delete the file from storage
          </p>
        </div>
      </div>
      <Switch
        checked={!confirm.option}
        onCheckedChange={(checked) => (confirm.option = !checked)}
        disabled={confirm.pending}
      />
    </label>
  </div>

  <div class="flex gap-3 pt-2">
    <Button
      variant="glass"
      rounded="full"
      size="sm"
      onclick={confirm.cancel}
      class="flex-1"
      disabled={confirm.pending}
    >
      Cancel
    </Button>
    <Button
      variant="danger"
      rounded="full"
      size="sm"
      onclick={confirm.accept}
      justify="center"
      class="flex-1 font-medium shadow-lg hover:shadow-xl transition-all duration-200"
      loading={confirm.pending}
    >
      {#snippet leftIcon()}
        <Icon icon="heroicons:trash" class="h-4 w-4" />
      {/snippet}
      Delete Media
    </Button>
  </div>
</div>
