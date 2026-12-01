import { type RequestEvent, error } from '@sveltejs/kit';

export class CollectionArchiveProxy {
  private static readonly _upstreamPath = '/api/collection';

  public static async forward({
    params,
    fetch,
  }: RequestEvent<{ id: string }>): Promise<Response> {
    const collectionId = encodeURIComponent(params.id);
    const upstream = await fetch(
      `${CollectionArchiveProxy._upstreamPath}/${collectionId}/download`,
      { redirect: 'manual' },
    );

    if (upstream.status >= 400) {
      error(upstream.status);
    }

    if (!upstream.ok) {
      return new Response(null, {
        status: upstream.status,
        headers: upstream.headers,
      });
    }

    if (!CollectionArchiveProxy._isArchive(upstream)) {
      error(404);
    }

    return new Response(upstream.body, {
      status: upstream.status,
      statusText: upstream.statusText,
      headers: CollectionArchiveProxy._headers(upstream),
    });
  }

  private static _isArchive(response: Response): boolean {
    const contentType = response.headers.get('content-type') ?? '';

    return contentType.startsWith('application/zip');
  }

  private static _headers(upstream: Response): Headers {
    const headers = new Headers();

    const disposition = upstream.headers.get('content-disposition');
    if (disposition) {
      headers.set('Content-Disposition', disposition);
    }

    // The declared length lets the browser flag a download cut short by a mid-stream failure.
    const length = upstream.headers.get('content-length');
    if (length) {
      headers.set('Content-Length', length);
    }

    headers.set('Content-Type', 'application/zip');
    headers.set('Cache-Control', 'private, no-store');
    headers.set('X-Content-Type-Options', 'nosniff');
    headers.set('X-Accel-Buffering', 'no');

    return headers;
  }
}
