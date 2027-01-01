import { tv } from 'tailwind-variants';

export const sliderTheme = tv({
  slots: {
    track:
      'relative h-1 w-full grow overflow-hidden rounded-full bg-on-surface-inverse/30',
    range:
      'absolute h-full bg-[oklch(from_var(--color-primary-solid)_max(l,0.7)_c_h)]',
    thumb:
      'block size-3.5 shrink-0 cursor-pointer rounded-full bg-on-surface-inverse shadow-md outline-none transition-[box-shadow] focus-visible:ring-[3px] focus-visible:ring-on-surface-inverse/50 disabled:pointer-events-none disabled:opacity-50',
  },
});
