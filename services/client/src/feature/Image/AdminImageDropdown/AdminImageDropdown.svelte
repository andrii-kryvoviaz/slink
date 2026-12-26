<script lang="ts">
  import { ImageDeleteConfirmation } from '@slink/feature/Image';
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
  } from '@slink/ui/components';

  import Icon from '@iconify/svelte';

  import type { ImageListingItem } from '@slink/api/Response';

  import { account } from '@slink/lib/auth/account.svelte';
  import { use } from '@slink/lib/state';
  import { Confirm } from '@slink/lib/state/core/confirm.svelte';
  import { Images } from '@slink/lib/state/entity';

  interface Props {
    image: ImageListingItem;
  }

  let { image = $bindable() }: Props = $props();

  const item = use(Images).item(() => image.id);

  const removal = use(Confirm<boolean>, {
    target: () => image.id,
    option: false,
    run: item.admin.remove,
  });

  const isGuestImage = $derived(image.owner.id === 'guest');
  const publicity = $derived(
    image.attributes.isPublic || account.is(image.owner.id),
  );
</script>

<div class="relative -mr-1.5">
  <ActionsMenu tone="ghost" label="Image actions">
    <DropdownSimpleGroup>
      {#if !removal.open && publicity}
        <DropdownSimpleItem
          on={{
            click: () => item.setPublic(!image.attributes.isPublic),
          }}
          closeOnSelect={false}
          loading={item.setPublic.pending}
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
      {#if !removal.open}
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
        <ImageDeleteConfirmation
          loading={removal.pending}
          preserveOnDisk={removal.option}
          onConfirm={removal.accept}
          onCancel={removal.cancel}
          onPreserveOnDiskChange={(checked: boolean) =>
            (removal.option = checked)}
        />
      {/if}
    </DropdownSimpleGroup>
  </ActionsMenu>
</div>
