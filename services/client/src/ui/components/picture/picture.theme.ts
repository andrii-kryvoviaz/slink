import { type VariantProps, tv } from 'tailwind-variants';

export const pictureTheme = tv({
  slots: {
    frame:
      'group relative flex w-full items-center justify-center overflow-hidden border-ring/12 bg-transparent @container',
    image: 'h-full w-full border-none [object-fit:inherit]',
    blank: 'absolute inset-0 bg-muted',
    loading:
      'pointer-events-none absolute inset-0 flex items-center justify-center bg-muted animate-pulse',
    glyph:
      'h-6 w-6 @[6rem]:h-8 @[6rem]:w-8 @[12rem]:h-12 @[12rem]:w-12 text-foreground-muted',
    error:
      'absolute inset-0 flex flex-col items-center justify-center bg-muted-soft',
    layout: '',
    badge: 'relative flex items-center justify-center bg-muted shadow-sm',
    icon: 'text-ring',
    warning:
      'absolute -bottom-1 -right-1 items-center justify-center rounded-full bg-warning/18 ring-1 @[6rem]:ring-2 ring-card',
    sign: 'text-warning',
    notice: 'hidden',
    title: 'text-sm font-medium text-foreground-soft',
    hint: 'text-xs text-foreground-muted max-w-50 leading-relaxed',
  },
  variants: {
    fit: {
      natural: {
        frame: 'object-contain',
      },
      cover: {
        frame: 'h-full object-cover',
      },
      contain: {
        frame:
          'h-full object-contain lg:h-[min(100cqh,calc(100cqw/var(--aspect)))] lg:w-[min(100cqw,calc(100cqh*var(--aspect)))]',
      },
    },
    status: {
      empty: {},
      pending: {},
      waiting: {},
      loading: { image: 'invisible absolute' },
      loaded: {},
      error: { image: 'invisible absolute' },
    },
    aside: {
      false: {
        layout:
          'flex flex-col items-center gap-1 @[12rem]:gap-4 px-2 @[12rem]:px-6 text-center',
        badge:
          'h-8 w-8 @[6rem]:h-12 @[6rem]:w-12 @[12rem]:h-16 @[12rem]:w-16 rounded-xl @[12rem]:rounded-2xl',
        icon: 'h-4 w-4 @[6rem]:h-6 @[6rem]:w-6 @[12rem]:h-8 @[12rem]:w-8',
        warning:
          'flex h-4 w-4 @[6rem]:h-5 @[6rem]:w-5 @[12rem]:h-6 @[12rem]:w-6',
        sign: 'h-2.5 w-2.5 @[6rem]:h-3 @[6rem]:w-3 @[12rem]:h-3.5 @[12rem]:w-3.5',
        notice: 'space-y-1.5 @[12rem]:block',
      },
      true: {
        layout:
          'grid size-full grid-rows-[minmax(0,1fr)_3rem_minmax(0,1fr)] justify-items-center px-2 text-center @max-[6rem]:grid-rows-[minmax(0,1fr)_1.25rem_minmax(0,1fr)]',
        badge:
          'row-start-1 self-end h-3.5 w-3.5 rounded-sm @[6rem]:mb-1 @[6rem]:h-7 @[6rem]:w-7 @[6rem]:rounded-lg @[13.5rem]:hidden',
        icon: 'h-2.5 w-2.5 @[6rem]:h-4 @[6rem]:w-4',
        warning: 'hidden @[6rem]:flex h-4 w-4',
        sign: 'h-2.5 w-2.5',
        notice:
          'absolute left-1 right-[calc(50%+1.75rem)] top-1/2 -translate-y-1/2 break-normal text-right @[13.5rem]:block',
        title: 'text-xs leading-none',
        hint: 'hidden',
      },
    },
  },
  defaultVariants: {
    fit: 'natural',
    aside: false,
  },
});

export type Fit = NonNullable<VariantProps<typeof pictureTheme>['fit']>;
