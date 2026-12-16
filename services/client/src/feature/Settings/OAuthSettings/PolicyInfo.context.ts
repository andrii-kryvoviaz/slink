import { context } from '@slink/lib/state';

type Policy = { readonly value: string };

export const Policy = context<Policy>();
