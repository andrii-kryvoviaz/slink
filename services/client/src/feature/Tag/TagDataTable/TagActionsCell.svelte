<script lang="ts">
  import { TagMoveDialog } from '@slink/feature/Tag';
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
  } from '@slink/ui/components';
  import type { ActionsMenuTone } from '@slink/ui/components';

  import Icon from '@iconify/svelte';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import Delete from './Delete.svelte';

  interface Props {
    tag: Tag;
    tone?: ActionsMenuTone;
    triggerClass?: string;
  }

  let { tag, tone = 'surface', triggerClass }: Props = $props();

  let deleteConfirmOpen = $state(false);
  let moveDialogOpen = $state(false);
  let dropdownOpen = $state(false);

  const handleDeleteClick = () => {
    deleteConfirmOpen = true;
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
    bind:open={
      () => dropdownOpen,
      (value) => {
        dropdownOpen = value;
        if (!value) deleteConfirmOpen = false;
      }
    }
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
      {:else if dropdownOpen}
        {#key tag.id}
          <Delete
            {tag}
            onConfirm={() => {
              deleteConfirmOpen = false;
              dropdownOpen = false;
            }}
            onCancel={cancelDelete}
          />
        {/key}
      {/if}
    </DropdownSimpleGroup>
  </ActionsMenu>
</div>

{#if moveDialogOpen}
  {#key tag.id}
    <TagMoveDialog
      {tag}
      bind:open={moveDialogOpen}
      onOpenChange={(o) => (moveDialogOpen = o)}
    />
  {/key}
{/if}
