import { type Page, expect } from '@playwright/test';

const OPEN_TIMEOUT = 3000;
const EVENT_TIMEOUT = 10000;

export type SseEvent = Record<string, any>;

export interface SseConnection {
  state: number;
  errors: number;
}

export const mentions =
  (...imageIds: string[]) =>
  (event: SseEvent) =>
    imageIds.includes(event.image?.id) || imageIds.includes(event.imageId);

export const isAdded = (imageId: string) => (event: SseEvent) =>
  event.event === 'image_added' && event.image?.id === imageId;

export const isRemoved = (imageId: string) => (event: SseEvent) =>
  event.event === 'image_removed' && event.imageId === imageId;

type RecordingWindow = Window & {
  __sseRecordings?: Record<string, unknown[]>;
  __sseConnections?: Record<string, { source: EventSource; errors: number }>;
};

export class SseRecorder {
  constructor(private readonly _page: Page) {}

  async subscribe(topic: string): Promise<void> {
    await this._page.evaluate(
      ({ topic, openTimeout }) => {
        const w = window as RecordingWindow;
        w.__sseRecordings ??= {};
        const recording: unknown[] = [];
        w.__sseRecordings[topic] = recording;

        const url = new URL('/sse', window.location.origin);
        url.searchParams.append('topic', topic);

        const source = new EventSource(url.toString(), {
          withCredentials: true,
        });
        source.onmessage = (event) => {
          recording.push(JSON.parse(event.data));
        };

        return new Promise<void>((resolve, reject) => {
          const timer = setTimeout(() => {
            source.close();
            reject(
              new Error(
                `SSE stream for ${topic} did not open (readyState ${source.readyState})`,
              ),
            );
          }, openTimeout);
          source.onopen = () => {
            clearTimeout(timer);
            resolve();
          };
          source.onerror = () => {
            if (source.readyState === EventSource.OPEN) {
              return;
            }
            clearTimeout(timer);
            source.close();
            reject(
              new Error(
                `SSE stream for ${topic} errored before opening (readyState ${source.readyState})`,
              ),
            );
          };
        });
      },
      { topic, openTimeout: OPEN_TIMEOUT },
    );
  }

  async connect(topic: string): Promise<void> {
    await this._page.evaluate((topic) => {
      const w = window as RecordingWindow;
      w.__sseConnections ??= {};

      const url = new URL('/sse', window.location.origin);
      url.searchParams.append('topic', topic);

      const connection = {
        source: new EventSource(url.toString(), { withCredentials: true }),
        errors: 0,
      };
      connection.source.onerror = () => {
        connection.errors += 1;
      };
      w.__sseConnections[topic] = connection;
    }, topic);
  }

  async connection(topic: string): Promise<SseConnection> {
    return this._page.evaluate((topic) => {
      const connection = (window as RecordingWindow).__sseConnections?.[topic];

      return {
        state: connection?.source.readyState ?? EventSource.CLOSED,
        errors: connection?.errors ?? 0,
      };
    }, topic);
  }

  async status(topic: string): Promise<number> {
    return this._page.evaluate(async (topic) => {
      const url = new URL('/sse', window.location.origin);
      url.searchParams.append('topic', topic);

      const controller = new AbortController();
      const response = await fetch(url, { signal: controller.signal });
      controller.abort();

      return response.status;
    }, topic);
  }

  async events<T = SseEvent>(topic: string): Promise<T[]> {
    return this._page.evaluate(
      (topic) => (window as RecordingWindow).__sseRecordings?.[topic] ?? [],
      topic,
    ) as Promise<T[]>;
  }

  async waitForEvent<T = SseEvent>(
    topic: string,
    predicate: (event: T) => boolean,
    timeout = EVENT_TIMEOUT,
  ): Promise<T> {
    await expect
      .poll(async () => (await this.events<T>(topic)).some(predicate), {
        timeout,
      })
      .toBe(true);

    return (await this.events<T>(topic)).find(predicate) as T;
  }

  async until<T = SseEvent>(
    topic: string,
    predicate: (event: T) => boolean,
    count: number,
    timeout = EVENT_TIMEOUT,
  ): Promise<T[]> {
    await expect
      .poll(
        async () => (await this.events<T>(topic)).filter(predicate).length,
        {
          timeout,
        },
      )
      .toBeGreaterThanOrEqual(count);

    return (await this.events<T>(topic)).filter(predicate);
  }
}
