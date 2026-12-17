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
  import type { CollectionResponse } from '@slink/api/Response';

  import { use } from '@slink/lib/state';
  import { Collections } from '@slink/lib/state/entity';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  import { toast } from '@slink/utils/ui/toast-sonner.svelte';

  interface Props {
    collection: CollectionResponse;
  }

  let { collection }: Props = $props();

  const item = use(Collections).item(() => collection.id);

  const pending = $derived(item.pending);

  let deleteConfirmOpen = $state(false);
  let deleteImages = $state(false);
  let editModalOpen = $state(false);

  const target = $derived(collection.id);
  $effect(() => {
    target;
    deleteConfirmOpen = false;
    deleteImages = false;
    editModalOpen = false;
  });

  const handleDeleteClick = () => {
    deleteConfirmOpen = true;
  };

  const confirmDelete = () => {
    if (pending) return;
    return item.remove(deleteImages);
  };

  const cancelDelete = () => {
    deleteConfirmOpen = false;
    deleteImages = false;
  };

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
      {#if !deleteConfirmOpen}
        <DropdownSimpleItem on={{ click: () => (editModalOpen = true) }}>
          {#snippet icon()}
            <Icon icon="ph:note-pencil" class="h-4 w-4" />
          {/snippet}
          <span>Edit</span>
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
        <CollectionDeletePopover
          {collection}
          loading={pending}
          {deleteImages}
          onConfirm={confirmDelete}
          onCancel={cancelDelete}
          onDeleteImagesChange={(checked) => (deleteImages = checked)}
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
            name: collection.name,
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
