import { Theme } from '@slink/lib/settings/Settings.enums';

export interface ThemeDescriptor {
  name: Theme;
  label: string;
}

const themeLabels: Record<Theme, () => string> = {
  [Theme.DEFAULT]: () => 'Default',
  [Theme.NORD]: () => /* @wc-ignore */ 'Nord',
  [Theme.CATPPUCCIN]: () => /* @wc-ignore */ 'Catppuccin',
  [Theme.GRUVBOX]: () => /* @wc-ignore */ 'Gruvbox',
  [Theme.ROSE_PINE]: () => /* @wc-ignore */ 'Rosé Pine',
  [Theme.TOKYO_NIGHT]: () => /* @wc-ignore */ 'Tokyo Night',
  [Theme.EVERFOREST]: () => /* @wc-ignore */ 'Everforest',
  [Theme.MONOCHROME]: () => /* @wc-ignore */ 'Monochrome',
};

export const themes: ThemeDescriptor[] = Object.values(Theme).map((name) => ({
  name,
  get label() {
    return themeLabels[name]();
  },
}));
