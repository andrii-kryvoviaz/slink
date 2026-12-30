import { cva } from 'class-variance-authority';

import type { Status } from '@slink/lib/state/upload/Item.svelte';

export const UploadProgressNumberTheme = cva('font-light tracking-tight', {
  variants: {
    size: {
      sm: 'text-3xl',
      md: 'text-4xl sm:text-5xl',
      lg: 'text-5xl sm:text-6xl',
    },
    shimmer: {
      true: 'bg-gradient-to-r from-foreground-soft via-ring to-foreground-soft bg-[length:200%_100%] animate-shimmer bg-clip-text text-transparent',
      false: 'text-foreground',
    },
    animated: {
      true: 'tabular-nums',
      false: '',
    },
  },
  defaultVariants: {
    size: 'sm',
    animated: false,
    shimmer: false,
  },
});

interface Mark {
  icon: string;
  class: string;
}

export const marks: Record<Status, Mark | null> = {
  pending: { icon: 'ph:clock', class: 'w-5 h-5 text-border-strong' },
  uploading: null,
  completed: {
    icon: 'ph:check-circle-fill',
    class: 'w-5 h-5 text-foreground-soft',
  },
  failed: { icon: 'ph:x-circle-fill', class: 'w-5 h-5 text-danger' },
  cancelled: { icon: 'ph:prohibit', class: 'w-5 h-5 text-foreground-subtle' },
};
