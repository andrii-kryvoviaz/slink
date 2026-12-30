import { throttle } from '#lib/utils/time/throttle.js';
import type { Attachment } from 'svelte/attachments';
import { on } from 'svelte/events';

import type { Direction } from './keyboard.js';

type Move = (direction: Direction) => boolean;

const limits = { wheel: 50, swipe: 50 } as const;
const timing = { wheel: 600 } as const;

function claimed(target: EventTarget | null) {
  return (
    target instanceof Element &&
    target.closest('[data-gestures="off"]') !== null
  );
}

export function wheel(move: Move): Attachment<HTMLElement> {
  return (node) => {
    const scroll = throttle(move, timing.wheel);
    return on(
      node,
      'wheel',
      (event) => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        if (claimed(event.target) || Math.abs(event.deltaY) <= limits.wheel)
          return;
        scroll(event.deltaY > 0 ? 'next' : 'prev');
      },
      { passive: false },
    );
  };
}

export function swipe(move: Move): Attachment<HTMLElement> {
  return (node) => {
    let origin: number | undefined;
    const start = on(
      node,
      'touchstart',
      (event) => {
        origin =
          !event.defaultPrevented &&
          event.touches.length === 1 &&
          !claimed(event.target)
            ? event.touches[0].clientY
            : undefined;
      },
      { passive: true },
    );
    const cancel = on(node, 'touchcancel', () => {
      origin = undefined;
    });
    const end = on(node, 'touchend', (event) => {
      const first = origin;
      origin = undefined;
      if (first === undefined || event.defaultPrevented || event.touches.length)
        return;
      const delta = first - event.changedTouches[0].clientY;
      if (Math.abs(delta) > limits.swipe) move(delta > 0 ? 'next' : 'prev');
    });
    return () => {
      start();
      cancel();
      end();
    };
  };
}
