<script lang="ts">
  import { CollectionPicker } from '@slink/feature/Collection';
  import OverlayAction from '@slink/feature/Image/Actions/OverlayAction/OverlayAction.svelte';
  import { Actions } from '@slink/feature/Image/Actions/context';

  import { use } from '@slink/lib/state';

  interface Props {
    display?: 'button' | 'item';
  }

  let { display = 'button' }: Props = $props();

  const { actions } = use(Actions);
</script>

<OverlayAction
  {display}
  icon="lucide:folder"
  label="Add to collection"
  overlayKey="collection"
  size="none"
>
  <CollectionPicker
    pickerState={actions.collectionPickerState}
    onCreate={() => actions.create('collection')}
    variant="popover"
    onClose={() => (actions.overlays.collection = false)}
  >
    {#snippet title()}Add to collection{/snippet}
  </CollectionPicker>
</OverlayAction>
