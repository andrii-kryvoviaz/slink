import { MERCURE_HUB_URL } from '$app/env/private';

import { HttpException, ServerException } from '@slink/api/Exceptions';

import { policies } from '@slink/lib/server/access/policies';
import { relay } from '@slink/lib/server/relay';
import { ready, topics } from '@slink/lib/services/mercure.service';

import type { RequestHandler } from './$types';

export const _access = policies.open;

const timing = { retry: 5000 } as const;

const later = () =>
  new Response(`retry: ${timing.retry}\n\n`, {
    headers: {
      'Content-Type': 'text/event-stream',
      'Cache-Control': 'no-cache',
    },
  });

export const GET: RequestHandler = async ({ url, locals }) => {
  const mercureUrl =
    MERCURE_HUB_URL || 'http://localhost:3333/.well-known/mercure';

  const requested = url.searchParams.getAll('topic').filter(Boolean);

  if (!requested.length) {
    return new Response('Missing topic parameter', { status: 400 });
  }

  const targetUrl = new URL(mercureUrl);
  for (const topic of requested) {
    targetUrl.searchParams.append('match', topic);
  }
  if (requested.every((topic) => topic.startsWith(topics.posters))) {
    targetUrl.searchParams.append('last_event_id', 'earliest');
  }

  let response: Response;

  try {
    const { token } = await locals.api.sse.token(requested);
    response = await fetch(targetUrl.toString(), {
      headers: {
        Accept: 'text/event-stream',
        Authorization: `Bearer ${token}`,
      },
    });
  } catch (e: unknown) {
    if (e instanceof HttpException) {
      return new Response(null, { status: e.status });
    }

    if (e instanceof ServerException || e instanceof TypeError) {
      return later();
    }

    throw e;
  }

  if (response.status >= 500) {
    return later();
  }

  if (!response.ok) {
    return new Response('Failed to connect to Mercure hub', {
      status: response.status,
    });
  }

  let stream = relay(response);
  if (stream && requested.includes(topics.explore)) {
    stream = stream.pipeThrough(
      new TransformStream({
        start(controller) {
          controller.enqueue(
            new TextEncoder().encode(`event: ${ready}\ndata: {}\n\n`),
          );
        },
      }),
    );
  }

  return new Response(stream, {
    headers: {
      'Content-Type': 'text/event-stream',
      'Cache-Control': 'no-cache',
      Connection: 'keep-alive',
    },
  });
};
