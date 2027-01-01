import { throttle } from '#lib/utils/time/throttle.js';

const timing = { download: 500 } as const;

export function guard(): () => boolean {
  const allow = throttle(() => true, timing.download);
  return () => Boolean(allow());
}

export function downloadByLink(link: string, filename: string) {
  const a = document.createElement('a');
  a.href = link;
  a.download = filename;
  a.click();
}
