<script lang="ts">
  import { ImageDeletePopover } from '@slink/feature/Image';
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
  icon="lucide:trash-2"
  label="Delete image"
  overlayKey="delete"
  variant="destructive"
  disabled={actions.removing}
>
  <ImageDeletePopover
    loading={actions.removing}
    close={() => (actions.overlays.delete = false)}
    confirm={({ preserveOnDiskAfterDeletion }) =>
      actions.handleDelete(preserveOnDiskAfterDeletion)}
  />
</OverlayAction>
