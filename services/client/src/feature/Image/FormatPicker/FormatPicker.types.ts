import type { Format } from '@slink/lib/settings/Type/MediaFormat';
import { targets } from '@slink/lib/settings/formats';

export interface FormatOption {
  value: string;
  label: string;
  extensions: string[];
  supportsAnimation: boolean;
}

const original: FormatOption = {
  value: 'original',
  label: 'Original',
  extensions: [],
  supportsAnimation: true,
};

export const formatOptions = (known: Format[]): FormatOption[] => [
  original,
  ...targets(known).map(({ extensions, target }) => ({
    value: extensions[0],
    label: target.label,
    extensions,
    supportsAnimation: target.animated,
  })),
];
