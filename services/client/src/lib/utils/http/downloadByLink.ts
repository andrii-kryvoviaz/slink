import { throttle } from '#lib/utils/time/throttle.js';

const timing = { download: 500 } as const;

export function guard(before?: () => void) {
  const allow = throttle(() => true, timing.download);

  return (event?: MouseEvent): boolean => {
    event?.stopPropagation();
    before?.();
    if (allow()) return true;
    event?.preventDefault();
    return false;
  };
}

export function downloadByLink(link: string, filename: string) {
  const a = document.createElement('a');
  a.href = link;
  a.download = filename;
  a.click();
}
