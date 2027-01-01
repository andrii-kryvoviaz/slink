import { tv } from 'tailwind-variants';

import type { State } from '../surface';

type Shade = 'plain' | 'on' | 'off' | 'done';

function shade({ pressed, done }: State): Shade {
  if (done) return 'done';
  if (pressed === undefined) return 'plain';
  if (pressed) return 'on';
  return 'off';
}

const icons = tv({
  base: 'h-4 w-4 transition-all duration-200 group-hover/control:scale-110',
  variants: {
    shade: {
      plain:
        'text-on-surface-inverse/80 group-hover/control:text-on-surface-inverse',
      on: 'text-on-surface-inverse drop-shadow-sm',
      off: 'text-on-surface-inverse/80 group-hover/control:text-accent',
      done: 'text-on-surface-inverse',
    },
  },
});

const counts = tv({
  variants: {
    shade: {
      plain: 'text-on-surface-inverse/80',
      on: 'text-on-surface-inverse drop-shadow-sm',
      off: 'text-on-surface-inverse/80',
      done: 'text-on-surface-inverse',
    },
  },
});

export const icon = (state: State) => icons({ shade: shade(state) });
export const count = (state: State) => counts({ shade: shade(state) });
