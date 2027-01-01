import type { Surface } from '../surface';
import Caret from './caret.svelte';
import Frame from './frame.svelte';
import Item from './item.svelte';
import * as theme from './theme';

const shared = {
  Item,
  spinner: true,
  tooltip: { side: 'bottom', sideOffset: 8 },
} as const;

export const bar: Surface = {
  ...shared,
  item: theme.bar,
  icon: theme.small,
  group: {
    Frame,
    class: theme.capsule,
    surface: {
      ...shared,
      Caret,
      item: theme.segment,
      icon: theme.small,
    },
  },
};

export const hero: Surface = {
  ...shared,
  item: theme.hero,
  icon: theme.medium,
  group: {
    Frame,
    class: theme.slab,
    surface: {
      ...shared,
      Caret,
      labelled: true,
      item: theme.block,
      icon: theme.large,
    },
  },
};
