import type { Reroute } from '@sveltejs/kit/hooks';

import { shareRoutes } from '#lib/routes/share.js';

import { locked } from '@slink/api/Response/Error/Locked';

type ShareRerouteRule = {
  match: RegExp;
  probe: (url: URL, match: RegExpMatchArray) => string;
};

const file: ShareRerouteRule = {
  match: /^\/(?:image|media)\/[0-9a-fA-F-]+\.[a-z0-9]+$/,
  probe: (url) => `${url.origin}/api${url.pathname}${url.search}`,
};

export class ShareReroute {
  private static readonly rules: Map<string, ShareRerouteRule> = new Map([
    ['image', file],
    ['media', file],
    [
      'collection',
      {
        match: /^\/collection\/([^/]+)$/,
        probe: (url: URL, m: RegExpMatchArray) =>
          `${url.origin}/api/collections/${m[1]}`,
      },
    ],
  ]);

  public static covers(pathname: string): boolean {
    return ShareReroute.rule(pathname) !== undefined;
  }

  private static rule(pathname: string): ShareRerouteRule | undefined {
    const [, segment, rest] = pathname.split('/', 3);
    if (rest === undefined) {
      return;
    }

    return ShareReroute.rules.get(segment);
  }

  public static handle: Reroute = async ({ url, fetch }) => {
    const rule = ShareReroute.rule(url.pathname);
    if (!rule) {
      return;
    }

    const match = url.pathname.match(rule.match);
    if (!match) {
      return;
    }

    try {
      const target = rule.probe(url, match);
      const probe = await fetch(target, { method: 'HEAD' });

      if (probe.status === 423) {
        const refusal = await fetch(target);
        const { shareId } = locked.parse(await refusal.json());
        if (!shareId) {
          return shareRoutes.unavailable;
        }
        return shareRoutes.locked(shareId);
      }

      if (probe.status === 404 || probe.status === 410) {
        return shareRoutes.unavailable;
      }
    } catch {
      return;
    }
  };
}
