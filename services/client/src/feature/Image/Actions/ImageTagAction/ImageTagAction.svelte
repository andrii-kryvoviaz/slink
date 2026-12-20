<script lang="ts">
  import Trigger from '@slink/feature/Image/Actions/Trigger.svelte';
  import { Actions } from '@slink/feature/Image/Actions/context';
  import { TagPicker } from '@slink/feature/Tag';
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
  <DropdownSimpleItem on={{ click: () => (actions.overlays.tag = true) }}>
    {#snippet icon()}<Icon icon="lucide:tag" class="h-4 w-4" />{/snippet}
    <span>Manage tags</span>
  </DropdownSimpleItem>
{:else}
  {#key context.image.id}
    <TagPicker
      selection={actions.tags}
      bind:open={actions.overlays.tag}
      contentProps={context.overlayContentProps}
    >
      {#snippet trigger({ props })}
        <Trigger
          {props}
          icon="lucide:tag"
          label="Manage tags"
          open={actions.overlays.tag}
        />
      {/snippet}
      {#snippet title()}Manage tags{/snippet}
    </TagPicker>
  {/key}
{/if}
