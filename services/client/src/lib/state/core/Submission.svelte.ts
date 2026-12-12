import { onDestroy } from 'svelte';

import { ValidationException } from '@slink/api/Exceptions';

import { LatestCall } from '@slink/lib/state/core/LatestCall';
import { printErrorsAsToastMessage } from '@slink/lib/utils/ui/printErrorsAsToastMessage';

export class Submission {
  private readonly latest = new LatestCall();
  pending = $state(false);
  errors = $state.raw<Record<string, string>>({});

  constructor() {
    onDestroy(() => this.latest.invalidate());
  }

  reset() {
    this.latest.invalidate();
    this.pending = false;
    this.errors = {};
  }

  async run<T>(
    request: () => Promise<T>,
    success: (value: T) => void,
    failure: (error: Error | undefined) => void = printErrorsAsToastMessage,
  ) {
    if (this.pending) return;
    const current = this.latest.enter();
    this.pending = true;
    this.errors = {};
    let value: T;
    try {
      value = await request();
    } catch (error) {
      if (!current()) return;
      if (error instanceof ValidationException) {
        this.errors = Object.fromEntries(
          error.violations.map(({ property, message }) => [property, message]),
        );
      } else {
        failure(error instanceof Error ? error : undefined);
      }
      return;
    } finally {
      if (current()) this.pending = false;
    }
    if (current()) success(value);
  }
}
