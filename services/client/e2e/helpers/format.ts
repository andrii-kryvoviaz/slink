export const clock = (seconds: number) =>
  `${Math.floor(seconds / 60)}:${String(Math.floor(seconds % 60)).padStart(2, '0')}`;

export function bytes(size: number) {
  if (size < 1024) return `${size} Bytes`;

  return `${Number((size / 1024).toFixed(2))} KB`;
}
