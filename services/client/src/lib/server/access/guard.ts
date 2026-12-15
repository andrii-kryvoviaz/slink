import type { RequestEvent } from '@sveltejs/kit';

export interface Guard {
  allows(event: RequestEvent): boolean;
  deny(event: RequestEvent): Promise<never> | never;
}
