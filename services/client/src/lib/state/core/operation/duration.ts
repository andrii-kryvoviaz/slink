import type {
  Call,
  Operation,
  Run,
} from '@slink/lib/state/core/operation/types';

export type Span = { readonly min?: number; readonly max?: number };

function hold(min: number) {
  if (min <= 0) return Promise.resolve();
  return new Promise((resolve) => setTimeout(resolve, min));
}

function limit<Input, Value>(
  next: Run<Input, Value>,
  call: Call<Input>,
  max: number | undefined,
) {
  if (max === undefined) return next(call);
  const timeout = AbortSignal.timeout(max);
  const late = new Promise<never>((_, reject) => {
    timeout.addEventListener('abort', () => reject(timeout.reason), {
      once: true,
    });
  });
  const signal = AbortSignal.any([call.signal, timeout]);
  return Promise.race([next({ ...call, signal }), late]);
}

export function duration<Input, Value>(
  span: Span | ((input: Input) => Span),
): Operation<Input, Value> {
  const measure = (input: Input): Span => {
    if (typeof span === 'function') return span(input);
    return span;
  };
  return {
    stage: 'request',
    group: 'duration',
    wrap: (next) => async (call) => {
      const { min = 0, max } = measure(call.input);
      const held = hold(min);
      try {
        return await limit(next, call, max);
      } finally {
        await held;
      }
    },
  };
}
