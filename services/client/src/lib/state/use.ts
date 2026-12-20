import {
  getAllContexts,
  getContext,
  hasContext,
  onDestroy,
  setContext,
  untrack,
} from 'svelte';

import { beforeNavigate } from '$app/navigation';

import { before } from '@slink/lib/routing/refresh';
import {
  type Constructor,
  Scope,
  provide as bind,
  context as owner,
} from '@slink/lib/state/scope';

const key = Symbol();
const scopes = new WeakMap<object, Scope>();

export type Context<Value> = { readonly [key]: readonly [] | readonly [Value] };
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

export function context<Value>(...fallback: [] | [Value]): Context<Value> {
  return { [key]: fallback };
}

function provide<Value, Provided extends Value>(
  token: Context<Value>,
  value: Provided,
): Provided {
  return setContext(token, value);
}

function local(): Scope {
  const contexts = getAllContexts();
  const existing = scopes.get(contexts);
  if (existing) return existing;
  const scope = new Scope({}, {}, owner(), untrack, before, 'component');
  scopes.set(contexts, scope);
  bind(scope);
  beforeNavigate(() => scope.advance());
  onDestroy(() => scope.dispose());
  return scope;
}

function create(token: Constructor, input: unknown) {
  if (token.length === 0) throw new Error(`${token.name} takes no input.`);
  return local().provide(token, () => new token(input as never));
}

function read(token: Token): unknown {
  if (typeof token !== 'function') {
    if (hasContext(token)) return getContext(token);
    const fallback = token[key];
    if (fallback.length === 1) return fallback[0];
    throw new Error('Required context is unavailable.');
  }
  const scope = owner();
  if (scope?.has(token)) return scope.get(token);
  if (token.length > 0) throw new Error(`${token.name} requires a parent.`);
  if (!scope) throw new Error('StateProvider is required.');
  return scope.get(token);
}

function resolve<Value>(token: Context<Value>): Value;
function resolve<State extends object>(
  token: new (...args: never[]) => State,
): State;
function resolve<State extends object, Input>(
  token: new (input: Input) => State,
  input: Input,
): State;
function resolve<const Tokens extends Composition>(
  tokens: Tokens,
): Values<Tokens>;
function resolve(
  tokens: Token | Composition,
  ...input: [] | [unknown]
): unknown {
  if (typeof tokens === 'function') {
    if (input.length === 1) return create(tokens, input[0]);
    return read(tokens);
  }
  if (key in tokens) return read(tokens);
  return Object.fromEntries(
    Object.entries(tokens).map(([name, token]) => [name, read(token)]),
  );
}

export const use = Object.assign(resolve, { provide });
