import { loadIcons } from '@iconify/svelte';

export const preloadIconSet = (icons: string[]): Promise<void> => {
  return new Promise((resolve) => {
    loadIcons(icons, (_loaded, _missing, pending, unsubscribe) => {
      if (pending.length === 0) {
        unsubscribe();
        resolve();
      }
    });
  });
};
