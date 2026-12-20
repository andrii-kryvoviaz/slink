export interface Pacer<Args extends unknown[]> {
  (...args: Args): void;
  cancel(): void;
  flush(): void;
  readonly pending: boolean;
}

class Hold<Args extends unknown[]> {
  timer?: ReturnType<typeof setTimeout>;
  args?: Args;

  private readonly _fn: (...args: Args) => void;

  constructor(fn: (...args: Args) => void) {
    this._fn = fn;
  }

  start(wait: number, done: () => void) {
    clearTimeout(this.timer);
    this.timer = setTimeout(done, wait);
  }

  cancel = () => {
    clearTimeout(this.timer);
    this.timer = undefined;
    this.args = undefined;
  };

  flush = () => {
    const { args } = this;
    this.cancel();
    if (args !== undefined) this._fn(...args);
  };
}

function attach<Args extends unknown[]>(
  call: (...args: Args) => void,
  hold: Hold<Args>,
): Pacer<Args>;
function attach(call: object, hold: Hold<unknown[]>) {
  return Object.defineProperties(call, {
    cancel: { value: hold.cancel },
    flush: { value: hold.flush },
    pending: { get: () => hold.timer !== undefined },
  });
}

export function debounce<Args extends unknown[]>(
  fn: (...args: Args) => void,
  wait: number,
): Pacer<Args> {
  const hold = new Hold(fn);
  return attach((...args: Args) => {
    hold.args = args;
    hold.start(wait, hold.flush);
  }, hold);
}

export function throttle<Args extends unknown[]>(
  fn: (...args: Args) => void,
  wait: number,
): Pacer<Args> {
  const hold = new Hold(fn);
  const run = (args: Args) => {
    hold.start(wait, close);
    fn(...args);
  };
  const close = () => {
    const { args } = hold;
    hold.timer = undefined;
    hold.args = undefined;
    if (args !== undefined) run(args);
  };
  return attach((...args: Args) => {
    if (hold.timer === undefined) {
      run(args);
    } else {
      hold.args = args;
    }
  }, hold);
}
