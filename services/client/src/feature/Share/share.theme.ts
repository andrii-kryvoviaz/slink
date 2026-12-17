import { tv } from 'tailwind-variants';

import type { Status } from '@slink/lib/state/entity/writer.svelte';

export const status = tv({
  slots: {
    line: 'inline-flex items-center gap-1 text-xs',
    icon: 'h-3.5 w-3.5 shrink-0',
  },
  variants: {
    kind: {
      saving: { line: 'text-foreground-muted' },
      saved: { line: 'text-success-text' },
      error: { line: 'text-danger' },
    },
    spinning: {
      true: { icon: 'animate-spin' },
    },
  },
});

export const icons = {
  saving: 'ph:spinner',
  saved: 'ph:check-circle',
  error: 'ph:warning',
} as const satisfies Record<NonNullable<Status>, string>;
