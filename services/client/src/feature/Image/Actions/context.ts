import type { MediaItem } from '@slink/api/Response';

import { context } from '@slink/lib/state';

import type { ImageActionsState } from './ImageActionsState.svelte';
import type { ActionLayout } from './actions.theme';

export type ImageActionsOverlayProps = {
  align: 'end';
  customAnchor?: HTMLElement;
};

export interface ImageActionsContext {
  readonly actions: ImageActionsState;
  readonly image: MediaItem;
  readonly layout: ActionLayout;
  readonly showLabels: boolean;
  readonly overlayContentProps: ImageActionsOverlayProps;
}

export const Actions = context<ImageActionsContext>();
