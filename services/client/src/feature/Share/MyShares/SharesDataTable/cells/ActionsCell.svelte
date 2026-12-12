<script lang="ts">
  import { Item, Popover as SharePopover } from '@slink/feature/Share';
  import { Button } from '@slink/ui/components/button';

  import Icon from '@iconify/svelte';

  import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

  interface Props {
    share: ShareListItemResponse;
    onUnpublished: (id: string) => Promise<void> | void;
    onExpiration: (date: string | null) => void;
    onPassword: (required: boolean) => void;
  }

  let { share, onUnpublished, onExpiration, onPassword }: Props = $props();
</script>

<div class="flex items-center justify-end">
  <Item {share} {onUnpublished} {onExpiration} {onPassword}>
    {#snippet children(state)}
      <SharePopover triggerLabel="Share actions" onUnpublish={state.unpublish}>
        {#snippet trigger()}
          <Button
            variant="glass"
            size="icon"
            padding="none"
            rounded="md"
            aria-label="Share actions"
          >
            <Icon icon="lucide:ellipsis" class="h-4 w-4" />
          </Button>
        {/snippet}
      </SharePopover>
    {/snippet}
  </Item>
</div>
