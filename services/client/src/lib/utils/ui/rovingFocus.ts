import { Key, direction } from './keyboard.js';

export function getNextRovingIndex(
  key: string,
  currentIndex: number,
  count: number,
): number | null {
  if (count <= 0) {
    return null;
  }

  if (key === Key.Home) {
    return 0;
  }

  if (key === Key.End) {
    return count - 1;
  }

  const step = direction(key);
  if (step === 'prev') return currentIndex === 0 ? count - 1 : currentIndex - 1;
  if (step === 'next') return currentIndex === count - 1 ? 0 : currentIndex + 1;
  return null;
}
