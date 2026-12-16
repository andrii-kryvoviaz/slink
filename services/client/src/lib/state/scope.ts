import { createContext } from 'svelte';

export type Constructor<Value extends object = object> = new (
  ...args: never[]
) => Value;
export type Slices = Readonly<Record<string, new () => object>>;

export const [current, provide, present] = createContext<Scope>();
const active: Scope[] = [];

export function context(): Scope | undefined {
  return active.at(-1) ?? (present() ? current() : undefined);
}

export function signal(): AbortSignal {
  return (active.at(-1) ?? current()).signal;
}

export function close(cleanup: () => void) {
  const scope = active.at(-1);
  if (!scope) throw new Error('close() requires state initialization.');
  scope.close(cleanup);
}

export function navigate(callback: () => void) {
  const scope = active.at(-1);
  if (!scope) throw new Error('navigate() requires state initialization.');
  scope.navigate(callback);
}

export class Scope {
  private readonly definitions = new Set<Constructor>();
  private readonly values = new Map<Constructor, object>();
  private readonly pending = new Set<Constructor>();
  private readonly cleanup = new Set<() => void>();
  private readonly navigation = new Set<() => void>();
  private readonly controller: AbortController | undefined;

  constructor(
    registrations: Slices,
    private readonly parent: Scope | undefined,
    private readonly run: (create: () => void) => void,
    private readonly observe: (callback: () => void) => () => void,
  ) {
    this.controller = parent ? undefined : new AbortController();
    if (!registrations || Array.isArray(registrations))
      throw new Error('State slices require an object.');
    for (const registration of Object.values(registrations)) {
      this.register(registration);
    }
  }

  private register(token: Constructor) {
    if (this.definitions.has(token))
      throw new Error('Duplicate state registration.');
    this.definitions.add(token);
  }

  get signal(): AbortSignal {
    if (this.controller) return this.controller.signal;
    if (this.parent) return this.parent.signal;
    throw new Error('State lifetime is unavailable.');
  }

  private owner(token: Constructor): Scope {
    if (this.definitions.has(token)) return this;
    return this.parent?.owner(token) ?? this;
  }

  get<Value extends object>(token: Constructor<Value>): Value {
    const owner = this.owner(token);
    owner.load(token);
    const value = owner.values.get(token);
    if (!(value instanceof token))
      throw new Error('Invalid state registration.');
    return value;
  }

  has(token: Constructor): boolean {
    const owner = this.owner(token);
    return owner.definitions.has(token) || owner.values.has(token);
  }

  private load(token: Constructor) {
    if (this.values.has(token)) return;
    if (this.pending.has(token)) throw new Error('Circular state dependency.');
    this.pending.add(token);
    active.push(this);
    try {
      this.run(() => {
        const value = new token();
        if (!(value instanceof token))
          throw new Error('Invalid state registration.');
        this.values.set(token, value);
      });
    } finally {
      active.pop();
      this.pending.delete(token);
    }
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
    this.controller?.abort();
    for (const cleanup of [...this.cleanup].reverse()) cleanup();
    this.cleanup.clear();
    this.navigation.clear();
    this.values.clear();
  }
}
