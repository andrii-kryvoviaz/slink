import type * as State from '@slink/feature/Share/State/State.svelte';

import { context } from '@slink/lib/state';

export type Share = State.Share;
export const Share = context<Share>();
