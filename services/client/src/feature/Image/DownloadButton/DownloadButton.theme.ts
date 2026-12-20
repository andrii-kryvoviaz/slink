import { type VariantProps, cva } from 'class-variance-authority';
import { tv } from 'tailwind-variants';

export const downloadButtonTheme = cva('group/download', {
  variants: {
    size: {
      sm: 'gap-1',
      md: 'gap-1.5',
      lg: 'gap-2',
    },
    variant: {
      default: '',
      subtle:
        'rounded-md px-2 py-1 hover:bg-accent-wash/50 dark:hover:bg-accent-wash/10',
      overlay: '',
      toolbar: '',
    },
  },
  compoundVariants: [
    {
      variant: ['default', 'subtle'],
      class:
        'relative inline-flex cursor-pointer items-center select-none transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring/85',
    },
  ],
  defaultVariants: {
    size: 'md',
    variant: 'default',
  },
});

const muted =
  'group-hover/download:scale-110 text-foreground-subtle group-hover/download:text-accent';

export const downloadIconTheme = tv({
  base: 'transition-all duration-200',
  variants: {
    size: {
      sm: 'w-4 h-4',
      md: 'w-5 h-5',
      lg: 'w-6 h-6',
    },
    variant: {
      default: muted,
      subtle: muted,
      overlay:
        'group-hover/download:scale-110 text-on-surface-inverse/80 group-hover/download:text-on-surface-inverse',
      toolbar: 'h-4 w-4',
    },
  },
  defaultVariants: {
    size: 'md',
    variant: 'default',
  },
});

type Variants = VariantProps<typeof downloadButtonTheme>;
export type DownloadButtonSize = NonNullable<Variants['size']>;
export type DownloadButtonVariant = NonNullable<Variants['variant']>;
