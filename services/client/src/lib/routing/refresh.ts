import { browser } from '$app/env';
import { refreshAll } from '$app/navigation';

const listeners = new Set<() => void>();

export function before(callback: () => void): () => void {
  if (!browser) return () => {};
  listeners.add(callback);
  return () => listeners.delete(callback);
}

export function refresh(...options: Parameters<typeof refreshAll>) {
  for (const callback of listeners) callback();
  return refreshAll(...options);
}
