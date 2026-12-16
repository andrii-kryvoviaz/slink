import { getContext, hasContext, setContext } from 'svelte';

import { type Constructor, context as owner } from '@slink/lib/state/scope';

const key = Symbol();

export type Context<Value> = { readonly [key]: Value | undefined };
type Token = Constructor | Context<unknown>;
type Composition = Record<string, Token>;
type Value<Token> =
  Token extends Constructor<infer State>
    ? State
    : Token extends Context<infer State>
      ? State
      : never;
type Values<Tokens extends Composition> = {
  [Key in keyof Tokens]: Value<Tokens[Key]>;
};

export function context<Value>(): Context<Value> {
  return { [key]: undefined };
}

export function provide<Value>(
  token: Context<Value>,
  value: NoInfer<Value>,
): void;
export function provide<Value extends object>(
  token: Constructor<Value>,
  value: NoInfer<Value>,
): void;
export function provide(token: Token, value: unknown): void {
  setContext(token, value);
}

function read(token: Token, optional: boolean): unknown {
  if (hasContext(token)) return getContext(token);
  if (typeof token !== 'function') {
    if (optional) return;
    throw new Error('Required context is unavailable.');
  }
  const scope = owner();
  if (optional) {
    if (scope?.has(token)) return scope.get(token);
    return;
  }
  if (token.length > 0) throw new Error('Required context is unavailable.');
  if (!scope) throw new Error('StateProvider is required.');
  return scope.get(token);
}

export function use<Value>(
  token: Context<Value>,
  options: { optional: true },
): Value | undefined;
export function use<Value>(token: Context<Value>): Value;
export function use<Value extends object>(
  token: Constructor<Value>,
  options: { optional: true },
): Value | undefined;
export function use<Value extends object>(token: Constructor<Value>): Value;
export function use<const Tokens extends Composition>(
  tokens: Tokens,
): Values<Tokens>;
export function use(
  tokens: Token | Composition,
  options?: { optional: true },
): unknown {
  if (typeof tokens === 'function' || key in tokens)
    return read(tokens, options?.optional ?? false);
  return Object.fromEntries(
    Object.entries(tokens).map(([name, token]) => [name, read(token, false)]),
  );
}
