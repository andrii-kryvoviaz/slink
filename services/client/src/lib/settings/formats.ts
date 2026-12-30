import type { Format } from '@slink/lib/settings/Type/MediaFormat';

type Convertible = Format & { target: NonNullable<Format['target']> };

export const of = (known: Format[], type: Format['type']) =>
  known.filter((format) => format.type === type);

export const find = (known: Format[], extension: string) =>
  known.find(({ extensions }) => extensions.includes(extension.toLowerCase()));

export const label = (known: Format[], mimeType: string): string => {
  const format = known.find(({ mimeTypes }) => mimeTypes.includes(mimeType));
  if (format) return format.label;

  const [, type] = mimeType.split('/');
  if (!type) return mimeType;

  return type.toUpperCase();
};

export const targets = (known: Format[]) =>
  known.filter((format): format is Convertible => format.target !== null);

export const rank = (order: readonly string[], name: string): number => {
  const index = order.indexOf(name.toLowerCase());
  if (index === -1) return order.length;
  return index;
};
