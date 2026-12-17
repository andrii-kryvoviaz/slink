export function message(errors: unknown, key: string): string | undefined {
  if (typeof errors !== 'object' || errors === null) return undefined;
  const value: unknown = Reflect.get(errors, key);
  if (typeof value === 'string') {
    return value;
  } else {
    return undefined;
  }
}
