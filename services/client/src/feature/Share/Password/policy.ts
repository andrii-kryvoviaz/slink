export const limits = { password: 6 } as const;

export function valid(text: string): boolean {
  return text.length >= limits.password;
}
