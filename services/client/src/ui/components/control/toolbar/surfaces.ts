import * as Toolbar from '@slink/ui/components/toolbar';

import type { Surface } from '../surface';
import Caret from './caret.svelte';
import Item from './item.svelte';
import * as theme from './theme';

const split = (surface: Surface): Surface => ({
  ...surface,
  group: { Frame: Toolbar.Group, surface },
});

export const overlay = split({
  Item,
  Caret,
  scheme: 'dark',
  tooltip: { sideOffset: 6, collisionPadding: 8 },
  item: () => 'group/control gap-1',
  icon: theme.icon,
  count: theme.count,
});

export const toolbar = split({
  Item,
  Caret,
  scheme: 'dark',
  tooltip: { sideOffset: 6, collisionPadding: 8, variant: 'dark' },
  item: () => 'group/control gap-1.5',
  icon: () => 'h-4 w-4 transition-all duration-200',
  count: () => 'text-sm leading-none',
});
