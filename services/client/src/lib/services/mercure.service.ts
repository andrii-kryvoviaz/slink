import type { ZodType } from 'zod';

export const ready = 'ready';
export const topics = { explore: 'feeds/explore' } as const;

const connections = new Map<string, ReturnType<typeof connect>>();

function connect(topic: string) {
  const url = new URL('/sse', window.location.origin);
  url.searchParams.set('topic', topic);
  const source = new EventSource(url, { withCredentials: true });
  const listeners = new Set<(payload: unknown) => void>();

  source.onmessage = (event) => {
    let payload: unknown;
    try {
      payload = JSON.parse(event.data);
    } catch {
      return;
    }
    for (const listener of listeners) listener(payload);
  };

  return { source, listeners };
}

export function subscribe<T extends object>(
  topic: string,
  schema: ZodType<T>,
  receive: (message: T) => void,
  onReady?: () => void,
) {
  let connection = connections.get(topic);
  if (!connection) {
    connection = connect(topic);
    connections.set(topic, connection);
  }

  const { source, listeners } = connection;
  const handle = (payload: unknown) => {
    const data = schema.safeParse(payload).data;
    if (data) receive(data);
  };

  listeners.add(handle);
  if (onReady) source.addEventListener(ready, onReady);
  return () => {
    if (onReady) source.removeEventListener(ready, onReady);
    if (!listeners.delete(handle) || listeners.size) return;
    source.close();
    connections.delete(topic);
  };
}
