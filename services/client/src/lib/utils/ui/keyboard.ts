export const Key = {
  Enter: 'Enter',
  Escape: 'Escape',
  ArrowUp: 'ArrowUp',
  ArrowDown: 'ArrowDown',
  ArrowLeft: 'ArrowLeft',
  ArrowRight: 'ArrowRight',
  Home: 'Home',
  End: 'End',
  Backspace: 'Backspace',
  Space: ' ',
} as const;

export type Direction = 'next' | 'prev';

export function direction(key: string): Direction | undefined {
  if (key === Key.ArrowUp || key === Key.ArrowLeft) return 'prev';
  if (key === Key.ArrowDown || key === Key.ArrowRight) return 'next';
}

export function blocked(event: KeyboardEvent) {
  const { target } = event;
  return (
    event.defaultPrevented ||
    event.isComposing ||
    (target instanceof HTMLElement &&
      (target.isContentEditable || target.matches('input, textarea, select')))
  );
}

export function plain(event: KeyboardEvent) {
  return (
    !blocked(event) &&
    !event.altKey &&
    !event.ctrlKey &&
    !event.metaKey &&
    !event.shiftKey
  );
}

export function arrows(move: (direction: Direction) => void) {
  return (event: KeyboardEvent) => {
    if (!plain(event)) {
      if (event.key === Key.Escape) event.stopPropagation();
      return;
    }
    const step = direction(event.key);
    if (!step) return;
    event.preventDefault();
    move(step);
  };
}
