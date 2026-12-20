import type { Keyed } from '@slink/lib/state/core/operation/types';

export function key<Input, Key>(by: (input: Input) => Key): Keyed<Input, Key> {
  return { stage: 'key', by };
}
