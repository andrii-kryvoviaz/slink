<script lang="ts">
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
  } from '@slink/ui/components';

  import Icon from '@iconify/svelte';

  import type { MediaItem } from '@slink/api/Response';

  import { account } from '@slink/lib/auth/account.svelte';
  import { use } from '@slink/lib/state';
  import { Confirm } from '@slink/lib/state/core/confirm.svelte';
  import { Library } from '@slink/lib/state/entity';

  import Removal from '../Removal/Removal.svelte';

  interface Props {
    item: MediaItem;
  }

  let { item }: Props = $props();

  const media = use(Library).item(() => item.id);

  const removal = use(Confirm<boolean>, {
    target: () => item.id,
    option: false,
    run: media.admin.remove,
  });

  const guest = $derived(item.owner.id === 'guest');
  const publicity = $derived(item.isPublic || account.is(item.owner.id));
</script>

<div class="relative -mr-1.5">
  <ActionsMenu tone="ghost" label="Media actions">
    <DropdownSimpleGroup>
      {#if !removal.open && publicity}
        <DropdownSimpleItem
          on={{
            click: () => media.setPublic(!item.isPublic),
          }}
          closeOnSelect={false}
          loading={media.setPublic.pending}
          disabled={guest}
        >
          {#snippet icon()}
            <Icon
              icon={item.isPublic ? 'ph:eye-slash' : 'ph:eye'}
              class="h-4 w-4 {guest ? 'text-foreground-muted' : ''}"
            />
          {/snippet}
          <span class={guest ? 'text-foreground-muted' : ''}>
            {item.isPublic ? 'Make Private' : 'Make Public'}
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
        <Removal confirm={removal} class="w-full max-w-sm p-2" />
      {/if}
    </DropdownSimpleGroup>
  </ActionsMenu>
</div>
