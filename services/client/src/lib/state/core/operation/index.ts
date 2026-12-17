export {
  type Deferred,
  defer,
} from '@slink/lib/state/core/operation/defer.svelte';
export { duration, type Span } from '@slink/lib/state/core/operation/duration';
export { failure, success } from '@slink/lib/state/core/operation/effect';
export { key } from '@slink/lib/state/core/operation/key';
export { ignore, queue } from '@slink/lib/state/core/operation/overlap';
export { debounce, throttle } from '@slink/lib/state/core/operation/pace';
export { report } from '@slink/lib/state/core/operation/report';
export type {
  Context,
  Keyed,
  Operation,
  Paced,
  Reader,
} from '@slink/lib/state/core/operation/types';
