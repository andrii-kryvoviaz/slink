import type { ZodType } from 'zod';

export const ready = 'ready';
export const topics = {
  explore: 'feeds/explore',
  posters: 'posters/',
} as const;

const connections = new Map<string, ReturnType<typeof connect>>();

function connect(requested: string[]) {
  const url = new URL('/sse', window.location.origin);
  for (const topic of requested) url.searchParams.append('topic', topic);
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

function find(topic: string | string[]) {
  const connection = connections.get(String(topic));
  if (connection?.source.readyState !== EventSource.CLOSED) return connection;
}

export const connected = (topic: string | string[]) => Boolean(find(topic));

export function subscribe<T extends object>(
  topic: string | string[],
  schema: ZodType<T>,
  receive: (message: T) => void,
  onReady?: () => void,
) {
  const key = String(topic);
  const connection = find(topic) ?? connect([topic].flat());
  connections.set(key, connection);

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
    if (connections.get(key) === connection) connections.delete(key);
  };
}
