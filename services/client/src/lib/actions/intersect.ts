import type { Attachment } from 'svelte/attachments';

export function intersect(enter: () => void): Attachment<HTMLElement> {
  return (node) => {
    const observer = new IntersectionObserver((entries) => {
      if (entries.some((entry) => entry.isIntersecting)) enter();
    });
    observer.observe(node);
    return () => observer.disconnect();
  };
}
