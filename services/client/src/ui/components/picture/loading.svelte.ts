import { status } from '../lazy-image/status';

export type Status =
  'empty' | 'pending' | 'waiting' | 'loading' | 'loaded' | 'error';

interface Input {
  readonly src?: string | null;
  readonly pending?: boolean;
}

export class Loading {
  image = $state<HTMLImageElement>();

  private _status: Status = $derived.by(() => {
    if (this.input.pending) return 'pending';
    if (!this.src) return 'empty';
    return status(this.image, this.src) ?? 'waiting';
  });

  constructor(private readonly input: Input) {}

  get src(): Input['src'] {
    return this.input.src;
  }

  get status(): Status {
    return this._status;
  }

  load = (): void => {
    this._status = 'loaded';
  };

  fail = (): void => {
    this._status = 'error';
  };
}
