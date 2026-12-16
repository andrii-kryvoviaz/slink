<script lang="ts">
  import OverlayAction from '@slink/feature/Image/Actions/OverlayAction/OverlayAction.svelte';
  import { Actions } from '@slink/feature/Image/Actions/context';
  import { TagPicker } from '@slink/feature/Tag';

  import { use } from '@slink/lib/state';

  interface Props {
    display?: 'button' | 'item';
  }

  let { display = 'button' }: Props = $props();

  const { actions } = use(Actions);
</script>

<OverlayAction
  {display}
  icon="lucide:tag"
  label="Manage tags"
  overlayKey="tag"
  size="none"
>
  <TagPicker
    pickerState={actions.tagPickerState}
    onCreate={() => actions.create('tag')}
    variant="popover"
    onClose={() => (actions.overlays.tag = false)}
  >
    {#snippet title()}Manage tags{/snippet}
  </TagPicker>
</OverlayAction>
