import { type RequestEvent, error } from '@sveltejs/kit';

import { mediaTypes } from '@slink/api/Response/Resource/ResourceResponse';

import { relay } from '@slink/lib/server/relay';

export class MediaProxy {
  private static readonly _upstreamPrefix = '/api/media';
  private static readonly _dotSegments = ['', '.', '..'];
  private static readonly _requestHeaders = ['Range', 'If-Range'];
  private static readonly _rangeHeaders = ['Accept-Ranges', 'Content-Range'];

  public static async forward({
    params,
    url,
    request,
    fetch,
  }: RequestEvent<{ path: string }>): Promise<Response> {
    const path = MediaProxy._resolvePath(params.path);
    const upstream = await fetch(
      `${MediaProxy._upstreamPrefix}/${path}${url.search}`,
      {
        method: request.method,
        headers: MediaProxy._pick(request.headers, MediaProxy._requestHeaders),
        redirect: 'manual',
      },
    );

    if (!upstream.ok) {
      return new Response(null, {
        status: upstream.status,
        headers: MediaProxy._pick(upstream.headers, MediaProxy._rangeHeaders),
      });
    }

    if (!MediaProxy._isMedia(upstream)) {
      error(404);
    }

    return MediaProxy._withCrossOriginAccess(upstream);
  }

  private static _resolvePath(path: string): string {
    const segments = path.split('/');

    if (segments.some((segment) => MediaProxy._dotSegments.includes(segment))) {
      error(404);
    }

    return segments.map(encodeURIComponent).join('/');
  }

  private static _pick(source: Headers, names: readonly string[]): Headers {
    const headers = new Headers();

    for (const name of names) {
      const value = source.get(name);

      if (value !== null) {
        headers.set(name, value);
      }
    }

    return headers;
  }

  private static _isMedia(response: Response): boolean {
    const [type] = (response.headers.get('content-type') ?? '').split('/');

    return mediaTypes.some((known) => known === type);
  }

  private static _withCrossOriginAccess(upstream: Response): Response {
    const headers = new Headers(upstream.headers);
    headers.set('Access-Control-Allow-Origin', '*');
    headers.set('Cross-Origin-Resource-Policy', 'cross-origin');

    return new Response(relay(upstream), {
      status: upstream.status,
      statusText: upstream.statusText,
      headers,
    });
  }
}
