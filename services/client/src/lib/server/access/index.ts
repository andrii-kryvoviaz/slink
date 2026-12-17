import type { RequestEvent } from '@sveltejs/kit';

import type { Guard } from './guard';
import { type Policy, policies } from './policies';

const declared = import.meta.glob<Policy | undefined>(
  [
    '/src/routes/**/+layout.server.ts',
    '/src/routes/**/+page.server.ts',
    '/src/routes/**/+server.ts',
  ],
  { import: '_access' },
);

const cache = new Map<string, Policy>();

const file = (folders: readonly string[], name: string): string =>
  ['/src/routes', ...folders, name].join('/');

const chain = (id: string): string[] => {
  const folders = id.split('/').filter((folder) => folder !== '');
  const files = [file(folders, '+page.server.ts'), file(folders, '+server.ts')];

  for (let depth = folders.length; depth >= 0; depth--) {
    files.push(file(folders.slice(0, depth), '+layout.server.ts'));
  }

  return files;
};

const nearest = async (id: string): Promise<Policy> => {
  for (const path of chain(id)) {
    const load = declared[path];

    if (!load) {
      continue;
    }

    const policy = await load();

    if (policy) {
      return policy;
    }
  }

  return policies.signed;
};

const policy = async (id: string): Promise<Policy> => {
  const cached = cache.get(id);

  if (cached) {
    return cached;
  }

  const resolved = await nearest(id);
  cache.set(id, resolved);

  return resolved;
};

const fallback = ({ isDataRequest, request }: RequestEvent): boolean =>
  isDataRequest &&
  new URL(request.url).searchParams.get('x-sveltekit-invalidated') === '1';

const denial = async (event: RequestEvent): Promise<Guard | undefined> => {
  const id = event.route.id;

  if (id === null || fallback(event)) {
    return undefined;
  }

  const guards = await policy(id);

  return guards.find((guard) => !guard.allows(event));
};

const enter = () => ({});

export const access = { policy, denial, enter };
