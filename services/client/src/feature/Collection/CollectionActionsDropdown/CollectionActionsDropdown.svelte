<script lang="ts">
  import { ApiClient } from '@slink/api';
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

  import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
  import Icon from '@iconify/svelte';

  import { ReactiveState } from '@slink/api/ReactiveState';
  import type { CollectionResponse } from '@slink/api/Response';

  import { Submission } from '@slink/lib/state/core/Submission.svelte';
  import { collections } from '@slink/lib/state/entity';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  const timing = { removal: 300 } as const;

  type Fields = { name: string; description?: string };

  interface Props {
    collection: CollectionResponse;
  }

  let { collection }: Props = $props();

  const store = collections();

  let deleteConfirmOpen = $state(false);
  let deleteImages = $state(false);
  let editModalOpen = $state(false);
  const edit = new Submission();

  const {
    isLoading: deleteIsLoading,
    error: deleteError,
    run: deleteCollection,
  } = ReactiveState(
    async () => {
      await ApiClient.collection.remove(collection.id, deleteImages);
      store.remove([collection.id]);
    },
    { minExecutionTime: timing.removal },
  );

  const handleDeleteClick = () => {
    deleteConfirmOpen = true;
  };

  const confirmDelete = async () => {
    await deleteCollection();

    if ($deleteError) {
      toast.error(messages.collection.failedToDelete);
      return;
    }

    deleteConfirmOpen = false;
    deleteImages = false;
  };

  const cancelDelete = () => {
    deleteConfirmOpen = false;
    deleteImages = false;
  };

  function close() {
    edit.reset();
    editModalOpen = false;
  }

  async function update(fields: Fields) {
    const updated = await ApiClient.collection.update(collection.id, fields);
    store.patch(collection.id, updated);
  }

  function save(fields: Fields) {
    return edit.run(
      () => update(fields),
      () => {
        close();
        toast.success(messages.collection.updated);
      },
      () => toast.error(messages.collection.failedToUpdate),
    );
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
          loading={$deleteIsLoading}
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
      initialData={{
        name: collection.name,
        description: collection.description ?? '',
      }}
      isSubmitting={edit.pending}
      errors={edit.errors}
      onSubmit={save}
      onCancel={close}
    />
  {/snippet}
</Dialog>
