import { Application } from '#lib/application/index.js';
import { browser } from '$app/env';
import { page } from '$app/state';

import type { ApiClientType } from './Client';

function client(): ApiClientType {
  if (browser) {
    return Application.api;
  }

  return page.data.api;
}

export const ApiClient: ApiClientType = new Proxy({} as ApiClientType, {
  get: (_, prop) => Reflect.get(client(), prop),
  has: (_, prop) => Reflect.has(client(), prop),
});
