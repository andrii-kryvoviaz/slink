export const relay = (upstream: Response): ReadableStream | null =>
  upstream.body?.pipeThrough(new TransformStream()) ?? null;
