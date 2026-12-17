import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { ignore, success } from '@slink/lib/state/core/operation';

export interface Input<Option> {
  readonly target?: () => unknown;
  readonly option: Option;
  readonly run: (option: Option) => unknown | Promise<unknown>;
}

export class Confirm<Option = void> {
  private readonly _input: Input<Option>;
  private readonly _action = mutation((option: Option) =>
    this._input.run(option),
  ).pipe(
    ignore(),
    success((result) => {
      if (result !== false) this.cancel();
    }),
  );

  open = $derived.by(() => {
    this._input.target?.();
    return false;
  });

  option = $derived.by(() => {
    this._input.target?.();
    return this._input.option;
  });

  constructor(input: Input<Option>) {
    this._input = input;
  }

  get pending() {
    return this._action.pending;
  }

  ask = (...given: [] | [Option]) => {
    if (given.length === 1) this.option = given[0];
    this.open = true;
  };

  cancel = () => {
    this.open = false;
    this.option = this._input.option;
  };

  accept = () => this._action(this.option).catch(() => {});
}
