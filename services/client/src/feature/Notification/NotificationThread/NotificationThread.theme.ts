import { type VariantProps, tv } from 'tailwind-variants';

export const notificationThread = tv({
  slots: {
    row: 'relative grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-2',
    flow: 'min-w-0 wrap-break-word',
    target:
      'enabled:cursor-pointer text-left outline-none before:absolute before:inset-0 before:rounded-sm before:content-[""] focus-visible:before:ring-2 focus-visible:before:ring-ring/50',
    hiddenAuthor: 'sr-only',
    text: '[&_[data-hashtag]]:relative [&_[data-hashtag]]:inline-block [&_[data-hashtag]]:max-w-full [&_[data-hashtag]]:truncate [&_[data-hashtag]]:py-0 [&_[data-hashtag]]:leading-none [&_[data-hashtag]]:whitespace-nowrap [&_[data-hashtag]]:align-bottom',
    toggleLabel: 'tabular-nums',
    quote: 'truncate text-xs text-foreground-subtle',
    quoteIcon: 'inline-block size-3 align-middle text-foreground-subtle',
  },
  variants: {
    single: {
      true: { target: 'absolute inset-0 w-full h-full' },
    },
  },
});

export type NotificationThreadVariants = VariantProps<
  typeof notificationThread
>;
