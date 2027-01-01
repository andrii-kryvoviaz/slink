import {
  type ButtonGroupItemVariant,
  buttonGroupItemVariants,
} from '@slink/ui/components/button-group';
import { tv } from 'tailwind-variants';

import { cn } from '@slink/utils/ui';

import type { State, Tone } from '../surface';

type Buttons = Record<Tone, ButtonGroupItemVariant>;
type Classes = Record<Tone, string>;

const single: Buttons = {
  default: 'default',
  primary: 'primary',
  danger: 'destructive',
};
const joined: Buttons = { ...single, default: 'secondary' };

const danger =
  'text-danger hover:text-danger hover:bg-danger-wash dark:hover:bg-danger-wash/20';
const inset =
  'rounded-none focus-visible:ring-inset focus-visible:ring-offset-0';
const neutral =
  'bg-border/75 text-foreground-soft hover:bg-border dark:bg-border-strong/55 dark:hover:bg-border-strong/75';
const primary =
  'bg-primary-surface text-on-primary-surface hover:bg-primary-surface-strong';

function style(buttons: Buttons, base: string, tones: Classes) {
  return ({ tone }: State) =>
    cn(buttonGroupItemVariants({ variant: buttons[tone] }), base, tones[tone]);
}

export const bar = style(single, 'rounded-full', {
  default: '',
  primary: '',
  danger,
});

export const hero = style(single, 'rounded-full h-auto min-w-0 flex-1 p-2', {
  default:
    'bg-transparent text-foreground-muted hover:text-foreground-soft hover:bg-hover',
  primary: '',
  danger: cn('bg-transparent', danger),
});

export const segment = style(joined, cn('h-full gap-1.5', inset), {
  default: cn('px-2.5', neutral),
  primary: cn('px-3', primary),
  danger: 'px-2.5',
});

export const block = style(
  joined,
  cn('h-auto min-w-0 flex-1 gap-2 px-5 py-2.5 text-sm', inset),
  { default: neutral, primary, danger: '' },
);

export const capsule = 'flex h-8 items-stretch overflow-hidden rounded-full';
export const slab =
  'flex flex-1 items-stretch overflow-hidden rounded-xl shadow-sm transition-shadow hover:shadow-md';
export const caret = cn(
  'h-full w-6 min-w-0 flex-none border-l-[0.5px] border-border-strong px-0',
  inset,
  neutral,
);

const icon = tv({
  variants: {
    size: {
      small: 'h-3.5 w-3.5 shrink-0',
      medium: 'h-4 w-4',
      large: 'h-5 w-5 shrink-0',
    },
    done: {
      true: 'text-success animate-in fade-in-0 zoom-in-0 duration-300 ease-[cubic-bezier(0.215,0.61,0.355,1)]',
    },
  },
});

export const small = ({ done }: State) => icon({ size: 'small', done });
export const medium = ({ done }: State) => icon({ size: 'medium', done });
export const large = ({ done }: State) => icon({ size: 'large', done });
