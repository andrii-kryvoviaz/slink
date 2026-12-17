import { type Mutation, mutation } from '@slink/lib/state/core/mutation.svelte';
import { ignore } from '@slink/lib/state/core/operation';

import { useAutoReset } from '@slink/utils/time/useAutoReset.svelte';

const timing = { copied: 1500 } as const;

export interface Input<Arg> {
  readonly write: (arg: Arg) => Promise<boolean>;
  readonly delay?: number;
}

export class Copy<Arg = void> {
  private readonly _flag: ReturnType<typeof useAutoReset>;
  private readonly _action: Mutation<Arg, void>;

  constructor(input: Input<Arg>) {
    const flag = useAutoReset(input.delay ?? timing.copied);
    this._flag = flag;
    this._action = mutation(async (arg: Arg) => {
      if (await input.write(arg)) flag.trigger();
    }).pipe(ignore());
  }

  get copied() {
    return this._flag.active;
  }

  get copying() {
    return this._action.pending;
  }

  copy = async (arg: Arg) => {
    await this._action(arg).catch(() => {});
  };
}
