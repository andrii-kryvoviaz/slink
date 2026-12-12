<script lang="ts">
  import { CollectionPickerList } from '@slink/feature/Collection';
  import {
    ImageItemPicker,
    type PickerVariant,
  } from '@slink/ui/components/picker';
  import type { Snippet } from 'svelte';

  import type { CollectionImagePickerState } from '@slink/lib/state/ImagePickerState.svelte';

  interface Props {
    pickerState: CollectionImagePickerState;
    onCreate: (name: string) => void;
    variant?: PickerVariant;
    title?: Snippet;
    onClose?: () => void;
    onToggle?: (result: { added: boolean; itemId: string }) => void;
  }

  let {
    pickerState,
    onCreate,
    variant = 'popover',
    title,
    onClose,
    onToggle,
  }: Props = $props();
</script>

<ImageItemPicker {pickerState} {variant} {title} {onClose} {onToggle}>
  {#snippet listView({
    items,
    selectedIds,
    isLoading,
    togglingId,
    variant: v,
    onToggle: toggle,
    onSearch,
  })}
    <CollectionPickerList
      collections={items}
      {selectedIds}
      {isLoading}
      {togglingId}
      variant={v}
      onToggle={toggle}
      {onSearch}
      create={{ detailed: onCreate }}
    />
  {/snippet}
</ImageItemPicker>
