<script lang="ts">
  import { CollectionPicker } from '@slink/feature/Collection';
  import {
    type ImageActionTarget,
    ImageActions,
    ImageDeletePopover,
    shareFormats,
  } from '@slink/feature/Image';
  import { TagPicker } from '@slink/feature/Tag';
  import {
    ActionsMenu,
    DropdownSimpleGroup,
    DropdownSimpleItem,
    DropdownSimpleSub,
  } from '@slink/ui/components';
  import { Overlay } from '@slink/ui/components/popover';

  import { page } from '$app/state';
  import Icon from '@iconify/svelte';

  interface Props {
    image: ImageActionTarget;
  }

  let { image = $bindable() }: Props = $props();

  const { settings } = page.data;
  let anchor = $state<HTMLElement>();
</script>

<ImageActions bind:image>
  {#snippet children(actions)}
    <div class="flex items-center justify-end" bind:this={anchor}>
      <ActionsMenu
        bind:open={actions.overlays.overflow}
        tone="surface"
        label="Image actions"
      >
        <DropdownSimpleGroup>
          <DropdownSimpleItem on={{ click: actions.handleDownload }}>
            {#snippet icon()}
              <Icon icon="lucide:download" class="h-4 w-4" />
            {/snippet}
            <span>Download</span>
          </DropdownSimpleItem>
          <DropdownSimpleItem
            on={{ click: () => (actions.overlays.collection = true) }}
          >
            {#snippet icon()}
              <Icon icon="lucide:folder" class="h-4 w-4" />
            {/snippet}
            <span>Add to collection</span>
          </DropdownSimpleItem>
          <DropdownSimpleItem
            on={{ click: () => (actions.overlays.tag = true) }}
          >
            {#snippet icon()}
              <Icon icon="lucide:tag" class="h-4 w-4" />
            {/snippet}
            <span>Manage tags</span>
          </DropdownSimpleItem>
          <DropdownSimpleSub>
            {#snippet icon()}
              <Icon icon="tabler:link" class="h-4 w-4" />
            {/snippet}
            {#snippet label()}
              <span>Copy link</span>
            {/snippet}
            {#each shareFormats as format (format.id)}
              <DropdownSimpleItem
                on={{
                  click: () => {
                    settings.share.format = format.id;
                    void actions.handleCopy(format.id);
                  },
                }}
              >
                {#snippet icon()}
                  <Icon icon={format.icon} class="h-4 w-4" />
                {/snippet}
                <span class="flex items-center justify-between gap-2">
                  <span>{format.label}</span>
                  {#if settings.share.format === format.id}
                    <Icon icon="lucide:check" class="h-4 w-4 shrink-0" />
                  {/if}
                </span>
              </DropdownSimpleItem>
            {/each}
          </DropdownSimpleSub>
          {#if actions.visibilityAllowed}
            <DropdownSimpleItem on={{ click: actions.handleVisibilityChange }}>
              {#snippet icon()}
                <Icon icon={actions.visibilityIcon} class="h-4 w-4" />
              {/snippet}
              {#if image.isPublic}
                <span>Make private</span>
              {:else}
                <span>Make public</span>
              {/if}
            </DropdownSimpleItem>
          {/if}
          <DropdownSimpleItem
            danger={true}
            on={{ click: () => (actions.overlays.delete = true) }}
          >
            {#snippet icon()}
              <Icon icon="lucide:trash-2" class="h-4 w-4" />
            {/snippet}
            <span>Delete image</span>
          </DropdownSimpleItem>
        </DropdownSimpleGroup>
      </ActionsMenu>
    </div>

    <Overlay
      bind:open={actions.overlays.collection}
      variant="floating"
      size="none"
      triggerClass="hidden"
      contentProps={{ align: 'end', customAnchor: anchor }}
    >
      <CollectionPicker
        pickerState={actions.collectionPickerState}
        onCreate={() => actions.create('collection')}
        variant="popover"
        onClose={() => (actions.overlays.collection = false)}
        onToggle={actions.handleCollectionToggle}
      >
        {#snippet title()}Add to collection{/snippet}
      </CollectionPicker>
    </Overlay>

    <Overlay
      bind:open={actions.overlays.tag}
      variant="floating"
      size="none"
      triggerClass="hidden"
      contentProps={{ align: 'end', customAnchor: anchor }}
    >
      <TagPicker
        pickerState={actions.tagPickerState}
        onCreate={() => actions.create('tag')}
        variant="popover"
        onClose={() => (actions.overlays.tag = false)}
        onToggle={actions.handleTagToggle}
      >
        {#snippet title()}Manage tags{/snippet}
      </TagPicker>
    </Overlay>

    <Overlay
      bind:open={actions.overlays.delete}
      variant="floating"
      triggerClass="hidden"
      contentProps={{ align: 'end', customAnchor: anchor }}
    >
      <ImageDeletePopover
        loading={actions.deleteIsLoading}
        close={() => (actions.overlays.delete = false)}
        confirm={({ preserveOnDiskAfterDeletion }) =>
          actions.handleDelete(preserveOnDiskAfterDeletion)}
      />
    </Overlay>
  {/snippet}
</ImageActions>
