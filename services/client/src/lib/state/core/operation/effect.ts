import type { Call, Operation } from '@slink/lib/state/core/operation/types';

function act<Input>(call: Call<Input>, effect: () => unknown) {
  call.acting = true;
  try {
    return effect();
  } finally {
    call.acting = false;
  }
}

export function success<Input, Value>(
  effect: (value: Value, input: Input) => unknown,
): Operation<Input, Value> {
  return {
    stage: 'effect',
    wrap: (next) => async (call) => {
      const value = await next(call);
      call.closed.throwIfAborted();
      await act(call, () => effect(value, call.input));
      return value;
    },
  };
}

export function failure<Input, Value>(
  effect: (cause: unknown, input: Input) => unknown,
): Operation<Input, Value> {
  return {
    stage: 'effect',
    wrap: (next) => async (call) => {
      try {
        return await next(call);
      } catch (cause) {
        if (!call.closed.aborted)
          await act(call, () => effect(cause, call.input));
        throw cause;
      }
    },
  };
}
