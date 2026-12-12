<script lang="ts">
  import {
    CollectionPicker,
    CreateCollectionDialog,
  } from '@slink/feature/Collection';

  import { createCollectionPickerState } from '@slink/lib/state/ImagePickerState.svelte';

  interface Props {
    imageId: string;
  }

  let { imageId }: Props = $props();

  const pickerState = createCollectionPickerState();
  let creating = $state(false);

  $effect(() => {
    pickerState.setImage(imageId);
    pickerState.load();
  });
</script>

<CollectionPicker
  {pickerState}
  onCreate={() => (creating = true)}
  variant="panel"
/>
<CreateCollectionDialog
  bind:open={creating}
  onCreated={(item) => pickerState.addItem(item)}
/>
