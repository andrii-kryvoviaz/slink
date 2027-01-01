import { locked } from '@slink/api/Response/Error/Locked';

export type Probe =
  | { state: 'locked'; share: string }
  | { state: 'unavailable' }
  | { state: 'answered'; response: Response };

export async function probe(
  address: string,
  fetch: typeof globalThis.fetch,
  method: 'HEAD' | 'GET' = 'HEAD',
): Promise<Probe> {
  let response = await fetch(address, { method });

  if (response.status === 423 && method === 'HEAD') {
    response = await fetch(address, { headers: { Range: 'bytes=0-0' } });

    if (response.status !== 423) {
      await response.body?.cancel();
    }
  }

  if (response.status === 423) {
    const { shareId } = locked.parse(await response.json());
    if (!shareId) {
      return { state: 'unavailable' };
    }

    return { state: 'locked', share: shareId };
  }

  if (response.status === 404 || response.status === 410) {
    return { state: 'unavailable' };
  }

  return { state: 'answered', response };
}
