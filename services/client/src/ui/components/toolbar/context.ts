import { context } from '@slink/lib/state';

import type { ToolbarButtonShape } from './toolbar.theme';

export type ToolbarTone = 'dark';
export type ToolbarSurface = 'toolbar' | 'floating';

export interface ToolbarContext {
  tone: ToolbarTone;
  surface: ToolbarSurface;
  withinRoot: boolean;
  shape: ToolbarButtonShape;
}

export const Toolbar = context<ToolbarContext>({
  tone: 'dark',
  surface: 'floating',
  withinRoot: false,
  shape: 'pill',
});
