<script lang="ts">
  import { ImageDeleteConfirmation } from '@slink/feature/Image';
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
  } from '@slink/ui/components';

  import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
  import Icon from '@iconify/svelte';

  import type { ImageListingItem } from '@slink/api/Response';

  import { Images } from '@slink/lib/state/entity';
  import { use } from '@slink/lib/state/use';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  interface Props {
    image: ImageListingItem;
  }

  let { image = $bindable() }: Props = $props();

  const images = use(Images);
  const item = images.item(() => image.id);

  let deleteConfirmOpen = $state(false);
  let preserveOnDiskAfterDeletion = $state(false);

  const isGuestImage = $derived(image.owner.id === 'guest');

  const handleVisibilityChange = async (value: boolean) => {
    const id = image.id;
    try {
      await images.setPublic(id, value, true);
    } catch (error) {
      if (images.active) toast.error(messages.image.failedToUpdateVisibility);
    }
  };

  const handleImageDeletion = () => {
    deleteConfirmOpen = true;
  };

  const confirmImageDeletion = async () => {
    const id = image.id;
    try {
      await images.remove(id, {
        preserve: preserveOnDiskAfterDeletion,
        admin: true,
      });
    } catch (error) {
      if (images.active) toast.error(messages.image.failedToDelete);
      return;
    }
    deleteConfirmOpen = false;
  };

  const cancelImageDeletion = () => {
    deleteConfirmOpen = false;
    preserveOnDiskAfterDeletion = false;
  };
</script>

<div class="relative -mr-1.5">
  <ActionsMenu tone="ghost" label="Image actions">
    <DropdownSimpleGroup>
      {#if !deleteConfirmOpen}
        <DropdownSimpleItem
          on={{
            click: () => handleVisibilityChange(!image.attributes.isPublic),
          }}
          closeOnSelect={false}
          loading={item.pending}
          disabled={isGuestImage}
        >
          {#snippet icon()}
            <Icon
              icon={image.attributes.isPublic ? 'ph:eye-slash' : 'ph:eye'}
              class="h-4 w-4 {isGuestImage ? 'text-foreground-muted' : ''}"
            />
          {/snippet}
          <span class={isGuestImage ? 'text-foreground-muted' : ''}>
            {image.attributes.isPublic ? 'Make Private' : 'Make Public'}
          </span>
        </DropdownSimpleItem>
      {/if}
    </DropdownSimpleGroup>

    <DropdownSimpleGroup>
      {#if !deleteConfirmOpen}
        <DropdownSimpleItem
          danger={true}
          on={{ click: handleImageDeletion }}
          closeOnSelect={false}
        >
          {#snippet icon()}
            <Icon icon="heroicons:trash" class="h-4 w-4" />
          {/snippet}
          <span>Delete</span>
        </DropdownSimpleItem>
      {:else}
        <ImageDeleteConfirmation
          loading={item.pending}
          preserveOnDisk={preserveOnDiskAfterDeletion}
          onConfirm={confirmImageDeletion}
          onCancel={cancelImageDeletion}
          onPreserveOnDiskChange={(checked: boolean) =>
            (preserveOnDiskAfterDeletion = checked)}
        />
      {/if}
    </DropdownSimpleGroup>
  </ActionsMenu>
</div>
