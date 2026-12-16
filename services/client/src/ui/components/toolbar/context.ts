import { context } from '@slink/lib/state';

export type ToolbarTone = 'dark';
export type ToolbarSurface = 'toolbar' | 'floating';

export interface ToolbarContext {
  tone: ToolbarTone;
  surface: ToolbarSurface;
  withinRoot: boolean;
}

export const Toolbar = context<ToolbarContext>();
