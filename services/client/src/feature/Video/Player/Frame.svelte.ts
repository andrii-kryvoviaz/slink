import type { Attachment } from 'svelte/attachments';
import { on } from 'svelte/events';

import type { Playback } from './Playback.svelte';

type NativeVideo = HTMLVideoElement & {
  webkitSupportsFullscreen?: boolean;
  webkitEnterFullscreen?(): void;
};

const timing = { idle: 3000 } as const;

export class Frame {
  container = $state() as HTMLElement;
  active: Element | null = $state(null);

  private _resting: boolean = $state(false);
  private timer: ReturnType<typeof setTimeout> | undefined;

  readonly fullscreen: boolean = $derived(
    !!this.active && this.active === this.container,
  );

  readonly idle: boolean = $derived.by(
    () => this._resting && !this.playback.paused && !this.playback.obstacle,
  );

  readonly expandable: boolean = $derived.by(
    () =>
      document.fullscreenEnabled ||
      (this.playback.loaded && !!this.native?.webkitSupportsFullscreen),
  );

  constructor(private readonly playback: Playback) {
    $effect(() => {
      if (playback.paused) return;

      this.wake();
      return () => clearTimeout(this.timer);
    });
  }

  activity: Attachment<HTMLElement> = (node) => {
    const stops = [
      on(node, 'pointermove', this.move),
      on(node, 'pointerleave', this.leave),
      on(node, 'click', this.wake),
    ];

    return () => stops.forEach((stop) => stop());
  };

  toggle = (): void => {
    if (!document.fullscreenEnabled) {
      if (this.native.webkitSupportsFullscreen) {
        this.native.webkitEnterFullscreen?.();
      }
      return;
    }

    if (this.fullscreen) {
      void document.exitFullscreen().catch(() => {});
      return;
    }

    void this.container.requestFullscreen().catch(() => {});
  };

  private readonly wake = (): void => {
    clearTimeout(this.timer);
    this._resting = false;
    if (this.playback.paused) return;

    this.timer = setTimeout(this.rest, timing.idle);
  };

  private readonly rest = (): void => {
    clearTimeout(this.timer);
    this._resting = true;
  };

  private readonly move = ({ pointerType }: PointerEvent): void => {
    if (pointerType === 'touch' && this.idle) return;

    this.wake();
  };

  private readonly leave = ({ pointerType }: PointerEvent): void => {
    if (pointerType !== 'mouse') return;

    this.rest();
  };

  private get native(): NativeVideo {
    return this.playback.video;
  }
}
