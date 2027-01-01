import { tick } from 'svelte';

import { ask } from './source';

export interface Input {
  readonly src: string;
  readonly duration: number;
}

export type Obstacle = 'unsupported' | 'unavailable';

const trial = 0.5;

export class Playback {
  video = $state() as HTMLVideoElement;
  paused: boolean = $state(true);
  current: number = $state(0);
  volume: number = $state(1);
  muted: boolean = $state(false);

  private _started: boolean = $state(false);
  private _loaded: boolean = $state(false);
  private _measured = $state<number>();
  private _obstacle = $state<Obstacle>();
  private _adjustable: boolean = $state(true);
  private _wanted = false;
  private _retried = false;

  constructor(private readonly input: Input) {
    $effect(() => {
      const probe = document.createElement('video');
      probe.volume = trial;

      const check = setTimeout(() => {
        this._adjustable = probe.volume === trial;
      });

      return () => clearTimeout(check);
    });
  }

  get src(): string {
    return this.input.src;
  }

  get source(): string | undefined {
    if (this._started) return this.src;
  }

  get duration(): number {
    return this._measured ?? this.input.duration;
  }

  set duration(value: number) {
    if (Number.isFinite(value)) {
      this._measured = value;
    }
  }

  get started(): boolean {
    return this._started;
  }

  get loaded(): boolean {
    return this._loaded;
  }

  get obstacle(): Obstacle | undefined {
    return this._obstacle;
  }

  get adjustable(): boolean {
    return this._adjustable;
  }

  start = async (): Promise<void> => {
    this._started = true;
    await tick();
    this.press();
  };

  toggle = (): void => {
    if (this.video.paused) {
      this.press();
      return;
    }

    this._wanted = false;
    this.video.pause();
  };

  seek = (target: number): void => {
    this.current = target;
  };

  setVolume = (value: number): void => {
    this.volume = value;
    this.muted = false;
  };

  toggleMute = (): void => {
    this.muted = !this.muted;
  };

  ready = (): void => {
    if (this.video.videoWidth === 0) {
      this._obstacle = 'unsupported';
      return;
    }

    this._loaded = true;
  };

  sync = (): void => {
    this.paused = this.video.paused;
  };

  fail = async (): Promise<void> => {
    const { error } = this.video;
    if (error?.code === MediaError.MEDIA_ERR_DECODE) {
      this._obstacle = 'unsupported';
      return;
    }

    this.video.pause();

    if (!this._wanted || error?.code === MediaError.MEDIA_ERR_NETWORK) {
      return;
    }

    const answer = await ask(this.src);
    if (!answer || this.video?.error !== error) {
      return;
    }

    if (answer === 'refused') {
      this._obstacle = 'unavailable';
      return;
    }

    if (this._loaded) {
      return;
    }

    if (this._retried) {
      this._obstacle = 'unsupported';
      return;
    }

    this._retried = true;
    this.resume();
  };

  private press(): void {
    this._wanted = true;
    this._retried = false;
    this.resume();
  }

  private resume(): void {
    if (this.video.error) {
      this.reload();
    }

    if (this.video.ended) {
      this.video.currentTime = 0;
    }

    void this.video.play().catch(() => {});
  }

  private reload(): void {
    const position = this.current;

    this.video.load();
    this.video.currentTime = position;
  }
}
