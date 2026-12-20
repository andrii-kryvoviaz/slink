export type Context = { readonly signal: AbortSignal };

export type Call<Input> = {
  readonly input: Input;
  readonly keys: readonly unknown[];
  readonly closed: AbortSignal;
  readonly signal: AbortSignal;
  acting: boolean;
};

export type Run<Input, Value> = (call: Call<Input>) => Promise<Value>;

export type Fetch<Key, Value> = {
  readonly key: Key;
  readonly value: Value | undefined;
  readonly signal: AbortSignal;
};

export type Load<Key, Value> = (call: Fetch<Key, Value>) => Promise<Value>;

export const stages = ['request', 'lock', 'effect', 'join', 'pace'] as const;

export type Stage = (typeof stages)[number];

export type Group = 'duration' | 'overlap' | 'pace' | 'defer';

export type Layer<Next> = {
  readonly stage: Stage;
  readonly group?: Group;
  wrap(next: Next): Next;
};

export type Operation<Input, Value> = Layer<Run<Input, Value>> & {
  readonly drop?: (reason: unknown) => void;
};

export type Reader<Key, Value, State extends object> = Layer<
  Load<Key, Value>
> & {
  readonly state: State;
};

export type Keyed<Input, Key> = {
  readonly stage: 'key';
  readonly by: (input: Input) => Key;
};

export type Paced<Input, Value, Mode> = Operation<Input, Value> & {
  readonly mode: Mode;
};
