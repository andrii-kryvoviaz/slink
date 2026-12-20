export function status(
  image: HTMLImageElement | undefined | null,
  src?: string | null,
): 'loading' | 'loaded' | 'error' | undefined {
  if (!src) return 'error';
  if (!image) return;
  if (image.getAttribute('src') !== src || !image.complete) return 'loading';
  return image.naturalWidth > 0 ? 'loaded' : 'error';
}
