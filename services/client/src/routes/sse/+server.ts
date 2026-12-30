import { MERCURE_HUB_URL } from '$app/env/private';

import { HttpException, ServerException } from '@slink/api/Exceptions';

import { policies } from '@slink/lib/server/access/policies';
import { relay } from '@slink/lib/server/relay';
import { ready, topics } from '@slink/lib/services/mercure.service';

import type { RequestHandler } from './$types';

export const _access = policies.open;

const timing = { retry: 5000 } as const;

export const GET: RequestHandler = async ({ url, locals }) => {
  const mercureUrl =
    MERCURE_HUB_URL || 'http://localhost:3333/.well-known/mercure';

  const topic = url.searchParams.get('topic');

  if (!topic) {
    return new Response('Missing topic parameter', { status: 400 });
  }

  let token: string;

  try {
    ({ token } = await locals.api.sse.token(topic));
  } catch (e: unknown) {
    if (e instanceof HttpException) {
      return new Response(null, { status: e.status });
    }

    if (e instanceof ServerException || e instanceof TypeError) {
      return new Response(`retry: ${timing.retry}\n\n`, {
        headers: {
          'Content-Type': 'text/event-stream',
          'Cache-Control': 'no-cache',
        },
      });
    }

    throw e;
  }

  const targetUrl = new URL(mercureUrl);
  targetUrl.searchParams.append('match', topic);

  const response = await fetch(targetUrl.toString(), {
    headers: {
      Accept: 'text/event-stream',
      Authorization: `Bearer ${token}`,
    },
  });

  if (!response.ok) {
    return new Response('Failed to connect to Mercure hub', {
      status: response.status,
    });
  }

  let stream = relay(response);
  if (stream && topic === topics.explore) {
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
