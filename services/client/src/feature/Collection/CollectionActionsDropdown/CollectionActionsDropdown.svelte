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
  import { onDestroy } from 'svelte';

  import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
  import Icon from '@iconify/svelte';

  import type { CreateCollectionRequest } from '@slink/api/Resources/CollectionResource';
  import type { CollectionResponse } from '@slink/api/Response';

  import { Collections } from '@slink/lib/state/entity';
  import { use } from '@slink/lib/state/use';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  interface Props {
    collection: CollectionResponse;
  }

  let { collection }: Props = $props();

  const store = use(Collections);

  let live = true;
  onDestroy(() => {
    live = false;
  });
  const pending = $derived(store.pending(collection.id));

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

  const confirmDelete = async () => {
    const id = collection.id;
    try {
      await store.erase(id, deleteImages);
      if (!live || collection.id !== id || !store.active) return;
      deleteConfirmOpen = false;
      deleteImages = false;
    } catch {
      if (live && collection.id === id && store.active)
        toast.error(messages.collection.failedToDelete);
    }
  };

  const cancelDelete = () => {
    deleteConfirmOpen = false;
    deleteImages = false;
  };

  function close() {
    editModalOpen = false;
  }

  function save(fields: CreateCollectionRequest) {
    return store.update(collection.id, fields);
  }

  function saved() {
    if (!editModalOpen || !store.active) return;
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
    <CreateCollectionForm
      mode="edit"
      open={editModalOpen}
      identity={collection.id}
      initialData={{
        name: collection.name,
        description: collection.description ?? '',
      }}
      onSubmit={save}
      onCreated={saved}
      onError={() => toast.error(messages.collection.failedToUpdate)}
      onCancel={close}
    />
  {/snippet}
</Dialog>
