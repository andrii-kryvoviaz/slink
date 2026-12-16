<script lang="ts">
  import { CreateCollectionDialog } from '@slink/feature/Collection';
  import {
    type ImageActionsState,
    createImageActionsState,
  } from '@slink/feature/Image/Actions/ImageActionsState.svelte';
  import {
    Actions,
    type ImageActionTarget,
    type ImageActionsContext,
  } from '@slink/feature/Image/Actions/context';
  import { CreateTagDialog } from '@slink/feature/Tag';
  import { TooltipProvider } from '@slink/ui/components/tooltip';
  import type { Snippet } from 'svelte';

  import { provide } from '@slink/lib/state';

  interface Props {
    image: ImageActionTarget;
    layout?: 'default' | 'hero' | 'compact';
    compactAnchor?: HTMLElement;
    children: Snippet<[ImageActionsState]>;
  }

  let {
    image = $bindable(),
    layout = 'default',
    compactAnchor,
    children,
  }: Props = $props();

  const actions = createImageActionsState({
    getImage: () => image,
  });

  const context: ImageActionsContext = {
    actions,
    get image() {
      return image;
    },
    get layout() {
      return layout === 'hero' ? 'hero' : 'default';
    },
    get showLabels() {
      return layout !== 'compact';
    },
    get overlayContentProps() {
      if (compactAnchor) {
        return { align: 'end' as const, customAnchor: compactAnchor };
      }
      return { align: 'end' as const };
    },
  };
  provide(Actions, context);
</script>

<TooltipProvider delayDuration={300}>
  {@render children(actions)}
</TooltipProvider>

<CreateCollectionDialog
  bind:open={actions.creating.collection}
  onCreated={(item) => actions.collectionPickerState.addItem(item)}
  onClose={actions.overlays.restore}
/>
<CreateTagDialog
  bind:open={actions.creating.tag}
  onCreated={(item) => actions.tagPickerState.addItem(item)}
  onClose={actions.overlays.restore}
/>
