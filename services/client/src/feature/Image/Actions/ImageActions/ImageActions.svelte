<script lang="ts">
  import { ImageActionsState } from '@slink/feature/Image/Actions/ImageActionsState.svelte';
  import {
    Actions,
    type ImageActionsContext,
  } from '@slink/feature/Image/Actions/context';
  import { TooltipProvider } from '@slink/ui/components/tooltip';
  import type { Snippet } from 'svelte';

  import type { MediaItem } from '@slink/api/Response';

  import { use } from '@slink/lib/state';

  interface Props {
    image: MediaItem;
    layout?: 'default' | 'hero' | 'compact';
    compactAnchor?: HTMLElement;
    children: Snippet<[ImageActionsState]>;
  }

  let { image, layout = 'default', compactAnchor, children }: Props = $props();

  const actions = use(ImageActionsState, {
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
  use.provide(Actions, context);
</script>

<TooltipProvider delayDuration={300}>
  {@render children(actions)}
</TooltipProvider>
