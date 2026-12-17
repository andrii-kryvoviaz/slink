import { createContext } from 'svelte';

export type Constructor<Value extends object = object> = new (
  ...args: never[]
) => Value;
type Bare = new () => object;
export type Slices = Readonly<Record<string, new (input: never) => object>>;
export type Input<Tokens extends Slices> = {
  readonly [
    Name in keyof Tokens as Tokens[Name] extends Bare ? never : Name
  ]: ConstructorParameters<Tokens[Name]>[0];
} & {
  readonly [
    Name in keyof Tokens as Tokens[Name] extends Bare ? Name : never
  ]?: never;
};

export const [current, provide, present] = createContext<Scope>();
const active: Scope[] = [];

export function initializing(): Scope | undefined {
  return active.at(-1);
}

export function context(): Scope | undefined {
  return initializing() ?? (present() ? current() : undefined);
}

export function signal(): AbortSignal {
  return (initializing() ?? current()).signal;
}

export function close(cleanup: () => void) {
  const scope = initializing();
  if (!scope) throw new Error('close() requires state initialization.');
  scope.close(cleanup);
}

export function navigate(callback: () => void) {
  const scope = initializing();
  if (!scope) throw new Error('navigate() requires state initialization.');
  scope.navigate(callback);
}

export class Scope {
  private readonly definitions = new Map<object, () => object>();
  private readonly values = new Map<object, object>();
  private readonly pending = new Set<object>();
  private readonly cleanup = new Set<() => void>();
  private readonly navigation = new Set<() => void>();
  private readonly controller = new AbortController();
  private readonly local: AbortSignal;

  constructor(
    registrations: Slices,
    input: Readonly<Record<string, unknown>>,
    private readonly parent: Scope | undefined,
    private readonly run: (create: () => void) => void,
    private readonly observe: (callback: () => void) => () => void,
    private readonly kind: 'provider' | 'component' = 'provider',
  ) {
    this.local = parent
      ? AbortSignal.any([parent.local, this.controller.signal])
      : this.controller.signal;
    if (!registrations || Array.isArray(registrations))
      throw new Error('State slices require an object.');
    for (const [name, token] of Object.entries(registrations)) {
      if (token.length > 0 && !(name in input))
        throw new Error(`${token.name} requires input.`);
      this.register(token, () => new token(input[name] as never));
    }
  }

  private register(token: object, create: () => object) {
    if (this.definitions.has(token))
      throw new Error('Duplicate state registration.');
    this.definitions.set(token, create);
  }

  private get account(): AbortSignal | undefined {
    const account = this.parent?.account;
    if (account) return account;
    if (this.kind === 'provider') return this.controller.signal;
  }

  get signal(): AbortSignal {
    return this.account ?? this.local;
  }

  private owner(token: Constructor): Scope | undefined {
    if (this.definitions.has(token) || this.values.has(token)) return this;
    const owner = this.parent?.owner(token);
    if (owner) return owner;
    if (this.kind === 'provider') return this;
  }

  provide<Value extends object, Args extends unknown[]>(
    token: new (...args: Args) => Value,
    create: () => Value,
  ) {
    this.register(token, create);
    return this.resolve(token, create);
  }

  get<Value extends object>(token: Constructor<Value>): Value {
    const owner = this.owner(token);
    if (!owner) throw new Error('StateProvider is required.');
    return owner.resolve(token, () => new token());
  }

  has(token: Constructor): boolean {
    const owner = this.owner(token);
    return !!owner && (owner.definitions.has(token) || owner.values.has(token));
  }

  private resolve<Value extends object, Args extends unknown[]>(
    token: new (...args: Args) => Value,
    fallback: () => Value,
  ): Value {
    if (!this.values.has(token)) {
      if (this.pending.has(token))
        throw new Error('Circular state dependency.');
      this.pending.add(token);
      active.push(this);
      try {
        this.run(() => {
          const create = this.definitions.get(token) ?? fallback;
          const value = create();
          if (value instanceof token) this.values.set(token, value);
        });
      } finally {
        active.pop();
        this.pending.delete(token);
      }
    }
    const value = this.values.get(token);
    if (!(value instanceof token))
      throw new Error('Invalid state registration.');
    return value;
  }

  close = (cleanup: () => void) => {
    this.cleanup.add(cleanup);
  };

  navigate = (callback: () => void) => {
    if (!this.navigation.size) this.close(this.observe(() => this.advance()));
    this.navigation.add(callback);
  };

  advance() {
    for (const callback of this.navigation) callback();
  }

  dispose() {
    this.controller.abort();
    for (const cleanup of [...this.cleanup].reverse()) cleanup();
    this.cleanup.clear();
    this.navigation.clear();
    this.definitions.clear();
    this.values.clear();
  }
}
