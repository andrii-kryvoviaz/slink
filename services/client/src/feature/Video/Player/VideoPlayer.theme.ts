import { tv } from 'tailwind-variants';

export const playerTheme = tv({
  slots: {
    frame: 'relative flex max-h-full min-h-0 flex-col overflow-hidden bg-black',
    screen: 'relative min-h-0 w-full',
    picture: 'block size-full object-contain',
    still: 'absolute inset-0 size-full object-contain',
    blank: 'absolute inset-0 bg-muted',
    start:
      'absolute inset-y-0 left-1/2 flex aspect-(--ratio) h-full max-w-full -translate-x-1/2 items-center justify-center',
    length:
      'absolute bottom-3 left-3 rounded bg-scrim/60 px-2 py-0.5 text-xs tabular-nums text-on-surface-inverse',
    notice:
      'absolute inset-0 flex flex-col items-center justify-center gap-4 bg-scrim/60 p-6 text-center text-on-surface-inverse',
    controls:
      'pointer-events-none absolute inset-x-0 bottom-0 bg-linear-to-t from-scrim/78 via-scrim/50 via-45% to-scrim/0 px-4 pt-18 pb-2.5 text-on-surface-inverse transition-opacity duration-200 ease-out has-focus-visible:opacity-100 has-data-active:opacity-100 motion-reduce:transition-none',
    rows: 'pointer-events-auto flex flex-col gap-0.5',
    row: 'flex items-center gap-2',
    button:
      'flex-none transition-colors hover:bg-on-surface-inverse/16 focus-visible:ring-on-surface-inverse/70',
    icon: 'size-4.5',
    seek: 'h-7',
    volume: 'group/volume flex min-w-0 items-center',
    level: [
      'pointer-events-none h-7 w-0 opacity-0 transition-[width,margin,opacity] duration-200 ease-out motion-reduce:transition-none',
      'group-hover/volume:pointer-events-auto group-hover/volume:mx-2 group-hover/volume:w-19 group-hover/volume:opacity-100',
      'group-has-focus-visible/volume:pointer-events-auto group-has-focus-visible/volume:mx-2 group-has-focus-visible/volume:w-19 group-has-focus-visible/volume:opacity-100',
      'group-has-data-active/volume:pointer-events-auto group-has-data-active/volume:mx-2 group-has-data-active/volume:w-19 group-has-data-active/volume:opacity-100',
      '[@media(hover:none)]:[pointer-events:inherit] [@media(hover:none)]:mx-2 [@media(hover:none)]:w-19 [@media(hover:none)]:opacity-100',
    ],
    time: 'flex flex-none gap-1 text-[13px]/4 font-medium tabular-nums',
    rest: 'text-on-surface-inverse/78',
  },
  variants: {
    fullscreen: {
      true: {
        screen: 'flex-1',
      },
      false: {
        frame:
          'w-[min(100%,max(20rem,calc(var(--limit,80dvh)*var(--ratio))))] rounded-lg',
        screen: 'aspect-(--ratio) max-h-(--limit,80dvh) min-h-28',
      },
    },
    idle: {
      true: {
        frame: 'cursor-none **:cursor-none',
        controls: 'opacity-0',
        rows: 'pointer-coarse:pointer-events-none',
      },
    },
  },
});
