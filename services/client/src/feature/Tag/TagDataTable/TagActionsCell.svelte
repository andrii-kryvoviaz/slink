<script lang="ts">
  import { TagDeletePopover, TagMoveDialog } from '@slink/feature/Tag';
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
  } from '@slink/ui/components';
  import type { ActionsMenuTone } from '@slink/ui/components';

  import Icon from '@iconify/svelte';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { mutation } from '@slink/lib/state/core/mutation.svelte';

  import { withMinDuration } from '@slink/utils/time/withMinDuration';

  const timing = { minimum: 300 } as const;

  interface Props {
    tag: Tag;
    onDelete: (tag: Tag) => Promise<void>;
    onMove: (tagId: string, newParentId: string | null) => Promise<void>;
    tone?: ActionsMenuTone;
    triggerClass?: string;
  }

  let {
    tag,
    onDelete,
    onMove,
    tone = 'surface',
    triggerClass,
  }: Props = $props();

  let deleteConfirmOpen = $state(false);
  let moveDialogOpen = $state(false);
  let dropdownOpen = $state(false);

  const removal = mutation(
    (_signal: AbortSignal, item: Tag) =>
      withMinDuration(onDelete(item), timing.minimum),
    {
      success: () => {
        deleteConfirmOpen = false;
        dropdownOpen = false;
      },
    },
  );

  const handleDeleteClick = () => {
    deleteConfirmOpen = true;
  };

  const confirmDelete = async () => {
    try {
      await removal(tag);
    } catch {}
  };

  const cancelDelete = () => {
    deleteConfirmOpen = false;
  };

  const handleMoveClick = () => {
    dropdownOpen = false;
    moveDialogOpen = true;
  };
</script>

<div class="flex items-center justify-end">
  <ActionsMenu
    bind:open={dropdownOpen}
    {tone}
    {triggerClass}
    label="Tag actions"
  >
    <DropdownSimpleGroup>
      {#if !deleteConfirmOpen}
        <DropdownSimpleItem on={{ click: handleMoveClick }}>
          {#snippet icon()}
            <Icon icon="lucide:arrow-right-left" class="h-4 w-4" />
          {/snippet}
          <span>Move</span>
        </DropdownSimpleItem>
        <DropdownSimpleItem
          danger={true}
          on={{ click: handleDeleteClick }}
          closeOnSelect={false}
        >
          {#snippet icon()}
            <Icon icon="heroicons:trash" class="h-4 w-4" />
          {/snippet}
          <span>Delete</span>
        </DropdownSimpleItem>
      {:else}
        <TagDeletePopover
          {tag}
          loading={removal.pending}
          onConfirm={confirmDelete}
          onCancel={cancelDelete}
        />
      {/if}
    </DropdownSimpleGroup>
  </ActionsMenu>
</div>

<TagMoveDialog
  {tag}
  bind:open={moveDialogOpen}
  onOpenChange={(o) => (moveDialogOpen = o)}
  {onMove}
/>
