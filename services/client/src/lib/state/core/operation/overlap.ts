import type { Call, Operation } from '@slink/lib/state/core/operation/types';

export function queue<Input, Value>(): Operation<Input, Value> {
  return {
    stage: 'lock',
    group: 'overlap',
    wrap: (next) => {
      const tails = new Map<unknown, Promise<unknown>>();
      return (call) => {
        const previous = Promise.allSettled(
          call.keys.map((key) => tails.get(key)),
        );
        const result = previous.then(() => next(call));
        for (const key of call.keys) tails.set(key, result);
        const clear = () => {
          for (const key of call.keys)
            if (tails.get(key) === result) tails.delete(key);
        };
        result.then(clear, clear);
        return result;
      };
    },
  };
}

export function ignore<Input, Value>(): Operation<Input, Value> {
  return {
    stage: 'join',
    group: 'overlap',
    wrap: (next) => {
      const running = new Map<
        unknown,
        { call: Call<Input>; result: Promise<Value> }
      >();
      return (call) => {
        for (const key of call.keys) {
          const active = running.get(key);
          if (active?.call.acting)
            return Promise.reject(
              new Error('A mutation cannot wait for itself.'),
            );
          if (active) return active.result;
        }
        const result = next(call);
        for (const key of call.keys) running.set(key, { call, result });
        const clear = () => {
          for (const key of call.keys)
            if (running.get(key)?.result === result) running.delete(key);
        };
        result.then(clear, clear);
        return result;
      };
    },
  };
}
