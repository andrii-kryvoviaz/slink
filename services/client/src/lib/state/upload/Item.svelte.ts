import { type Options, Session } from '@slink/lib/services/upload/Session';
import * as failure from '@slink/lib/services/upload/failure';
import { randomId } from '@slink/lib/utils/string/randomId';

export type Phase =
  | { status: 'pending' }
  | { status: 'uploading'; progress: number }
  | { status: 'completed'; id: string }
  | { status: 'failed'; error: Error; progress: number }
  | { status: 'cancelled' };

export type Status = Phase['status'];

export class Item {
  readonly id = randomId('upload');
  phase: Phase = $state.raw({ status: 'pending' });

  private session?: Session;
  private controller?: AbortController;

  constructor(readonly file: File) {}

  get status(): Status {
    return this.phase.status;
  }

  get pending() {
    return this.phase.status === 'pending';
  }

  get active() {
    return this.pending || this.phase.status === 'uploading';
  }

  get completed() {
    return this.phase.status === 'completed';
  }

  get failed() {
    return this.phase.status === 'failed';
  }

  get progress() {
    if (this.completed) return 100;
    if ('progress' in this.phase) return this.phase.progress;
    return 0;
  }

  get media() {
    if (this.phase.status === 'completed') return this.phase.id;
  }

  get error() {
    if (this.phase.status === 'failed') return this.phase.error;
  }

  async run(options: Options): Promise<void> {
    const controller = new AbortController();
    const { signal } = controller;
    this.controller = controller;
    this.phase = { status: 'uploading', progress: 0 };

    try {
      this.session ??= await Session.open(this.file, options, signal);
      const id = await this.session.send(signal, (progress) => {
        this.phase = { status: 'uploading', progress };
      });
      this.phase = { status: 'completed', id };
      this.session = undefined;
    } catch (cause) {
      if (signal.aborted) return;
      if (failure.expired(cause)) this.session = undefined;
      this.phase = {
        status: 'failed',
        error: failure.readable(cause),
        progress: this.progress,
      };
    }
  }

  cancel() {
    this.controller?.abort();
    void this.session?.abort();
    this.session = undefined;
    if (this.active) this.phase = { status: 'cancelled' };
  }
}
