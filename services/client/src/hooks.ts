import { ShareReroute } from '@slink/feature/Share';
import type { Transport } from '@sveltejs/kit/hooks';

import { Application } from '#lib/application/index.js';

import { API_CLIENT_BRAND } from '@slink/api/Client';

import { sequenceReroute } from '@slink/lib/routing/reroute';

export const reroute = sequenceReroute(ShareReroute.handle);

export const transport: Transport = {
  ApiClient: {
    encode: (value) =>
      value && typeof value === 'object' && API_CLIENT_BRAND in value && [0],
    decode: () => Application.api,
  },
};
