<script lang="ts">
  import {
    CollectionDeletePopover,
    CreateCollectionForm,
  } from '@slink/feature/Collection';
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
  } from '@slink/ui/components';
  import { Dialog } from '@slink/ui/components/dialog';

  import Icon from '@iconify/svelte';

  import type { CreateCollectionRequest } from '@slink/api/Resources/CollectionResource';
  import type { CollectionItem } from '@slink/api/Response';

  import { use } from '@slink/lib/state';
  import { Confirm } from '@slink/lib/state/core/confirm.svelte';
  import { Collections } from '@slink/lib/state/entity';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  import { toast } from '@slink/utils/ui/toast-sonner.svelte';

  interface Props {
    collection: CollectionItem;
  }

  let { collection }: Props = $props();

  const item = use(Collections).item(() => collection.id);

  const removal = use(Confirm<boolean>, {
    target: () => collection.id,
    option: false,
    run: item.remove,
  });

  let editModalOpen = $state(false);

  function close() {
    editModalOpen = false;
  }

  function save(fields: CreateCollectionRequest) {
    return item.rename(fields);
  }

  function saved() {
    close();
    toast.success(messages.collection.updated);
  }
</script>

<div class="relative">
  <ActionsMenu tone="surface" label="Collection actions">
    <DropdownSimpleGroup>
      {#if !removal.open}
        <DropdownSimpleItem on={{ click: () => (editModalOpen = true) }}>
          {#snippet icon()}
            <Icon icon="ph:note-pencil" class="h-4 w-4" />
          {/snippet}
          <span>Edit</span>
        </DropdownSimpleItem>
        <DropdownSimpleItem
          danger={true}
          on={{ click: () => removal.ask() }}
          closeOnSelect={false}
        >
          {#snippet icon()}
            <Icon icon="heroicons:trash" class="h-4 w-4" />
          {/snippet}
          <span>Delete</span>
        </DropdownSimpleItem>
      {:else}
        <CollectionDeletePopover
          collection={collection.collection}
          loading={removal.pending}
          deleteImages={removal.option}
          onConfirm={removal.accept}
          onCancel={removal.cancel}
          onDeleteImagesChange={(checked) => (removal.option = checked)}
        />
      {/if}
    </DropdownSimpleGroup>
  </ActionsMenu>
</div>

<Dialog
  open={editModalOpen}
  onOpenChange={(open) => {
    if (!open) close();
  }}
  size="md"
>
  {#snippet children()}
    {#if editModalOpen}
      {#key collection.id}
        <CreateCollectionForm
          mode="edit"
          initialData={{
            name: collection.collection.name,
            description: collection.description ?? '',
          }}
          onSubmit={save}
          onCreated={saved}
          onError={() => toast.error(messages.collection.failedToUpdate)}
          onCancel={close}
        />
      {/key}
    {/if}
  {/snippet}
</Dialog>
