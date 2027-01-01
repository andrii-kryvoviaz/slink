<script lang="ts">
  import { CollectionPicker } from '@slink/feature/Collection';
  import {
    ImageActions,
    ImageDeletePopover,
    effectiveFormat,
    offeredFormats,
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

  import type { MediaItem } from '@slink/api/Response';

  interface Props {
    image: MediaItem;
  }

  let { image }: Props = $props();

  let anchor = $state<HTMLElement>();

  const formats = $derived(offeredFormats(image.type));
  const marked = $derived(
    effectiveFormat(page.data.settings.share.format, image.type),
  );
</script>

<ImageActions {image}>
  {#snippet children(actions)}
    <div class="flex items-center justify-end" bind:this={anchor}>
      <ActionsMenu
        bind:open={actions.overlays.overflow}
        tone="surface"
        label="Media actions"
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
            {#each formats as format (format.id)}
              <DropdownSimpleItem
                on={{
                  click: () => {
                    page.data.settings.share.format = format.id;
                    void actions.handleCopy(format.id);
                  },
                }}
              >
                {#snippet icon()}
                  <Icon icon={format.icon} class="h-4 w-4" />
                {/snippet}
                <span class="flex items-center justify-between gap-2">
                  <span>{format.label}</span>
                  {#if marked === format.id}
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
            <span>Delete media</span>
          </DropdownSimpleItem>
        </DropdownSimpleGroup>
      </ActionsMenu>
    </div>

    {#key image.id}
      <CollectionPicker
        hidden
        selection={actions.collections}
        bind:open={actions.overlays.collection}
        contentProps={{ align: 'end', customAnchor: anchor }}
      >
        {#snippet title()}Add to collection{/snippet}
      </CollectionPicker>
      <TagPicker
        hidden
        selection={actions.tags}
        bind:open={actions.overlays.tag}
        contentProps={{ align: 'end', customAnchor: anchor }}
      >
        {#snippet title()}Manage tags{/snippet}
      </TagPicker>
    {/key}

    <Overlay
      bind:open={actions.overlays.delete}
      variant="floating"
      triggerClass="hidden"
      contentProps={{ align: 'end', customAnchor: anchor }}
    >
      <ImageDeletePopover
        loading={actions.removing}
        close={() => (actions.overlays.delete = false)}
        confirm={({ preserveOnDiskAfterDeletion }) =>
          actions.handleDelete(preserveOnDiskAfterDeletion)}
      />
    </Overlay>
  {/snippet}
</ImageActions>
