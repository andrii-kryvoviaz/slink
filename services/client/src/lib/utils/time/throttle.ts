export function throttle<T extends (...args: never[]) => unknown>(
  fn: T,
  ms = 0,
) {
  let lastCall = 0;
  return function (this: ThisParameterType<T>, ...args: Parameters<T>) {
    const now = Date.now();
    if (now - lastCall < ms) return;
    const previous = lastCall;
    lastCall = now;
    const result = fn.apply(this, args);
    if (result === false) lastCall = previous;
    return result;
  };
}
