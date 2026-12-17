export type Edits<T> = {
  added: readonly T[];
  removed: readonly string[];
};

export function assignment<T extends { id: string }>(
  current: readonly T[] | undefined,
  { added, removed }: Edits<T>,
): T[] {
  const excluded = new Set(removed);
  const items = (current ?? []).filter(({ id }) => !excluded.has(id));
  const ids = new Set(items.map(({ id }) => id));
  for (const item of added) {
    if (ids.has(item.id)) continue;
    ids.add(item.id);
    items.push(item);
  }
  return items;
}
