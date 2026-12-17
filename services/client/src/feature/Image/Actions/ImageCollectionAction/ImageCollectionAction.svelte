<script lang="ts">
  import { CollectionPicker } from '@slink/feature/Collection';
  import Trigger from '@slink/feature/Image/Actions/Trigger.svelte';
  import { Actions } from '@slink/feature/Image/Actions/context';
  import { DropdownSimpleItem } from '@slink/ui/components';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  interface Props {
    display?: 'button' | 'item';
  }

  let { display = 'button' }: Props = $props();

  const context = use(Actions);
  const { actions } = context;
</script>

{#if display === 'item'}
  <DropdownSimpleItem
    on={{ click: () => (actions.overlays.collection = true) }}
  >
    {#snippet icon()}<Icon icon="lucide:folder" class="h-4 w-4" />{/snippet}
    <span>Add to collection</span>
  </DropdownSimpleItem>
{:else}
  {#key context.image.id}
    <CollectionPicker
      selection={actions.collections}
      bind:open={actions.overlays.collection}
      contentProps={context.overlayContentProps}
    >
      {#snippet trigger({ props })}
        <Trigger
          {props}
          icon="lucide:folder"
          label="Add to collection"
          open={actions.overlays.collection}
        />
      {/snippet}
      {#snippet title()}Add to collection{/snippet}
    </CollectionPicker>
  {/key}
{/if}
