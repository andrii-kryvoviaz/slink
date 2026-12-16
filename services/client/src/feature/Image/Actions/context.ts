import type { Tag } from '@slink/api/Resources/TagResource';
import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';

import { context } from '@slink/lib/state';

import type { ImageActionsState } from './ImageActionsState.svelte';
import type { ActionLayout } from './actions.theme';

export interface ImageActionTarget {
  id: string;
  fileName: string;
  isPublic: boolean;
  collectionIds?: string[];
  collections?: CollectionReference[];
  tagIds?: string[];
  tags?: Tag[];
}

export type ImageActionsOverlayProps = {
  align: 'end';
  customAnchor?: HTMLElement;
};

export interface ImageActionsContext {
  readonly actions: ImageActionsState;
  readonly image: ImageActionTarget;
  readonly layout: ActionLayout;
  readonly showLabels: boolean;
  readonly overlayContentProps: ImageActionsOverlayProps;
}

export const Actions = context<ImageActionsContext>();
