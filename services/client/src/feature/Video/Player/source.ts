const passing: readonly number[] = [408, 429];

const passes = (status: number) => status >= 500 || passing.includes(status);

export async function ask(
  src: string,
): Promise<'served' | 'refused' | undefined> {
  try {
    const { status, headers } = await fetch(src, {
      method: 'HEAD',
      cache: 'no-store',
    });
    if (passes(status)) return;
    if (headers.get('content-type')?.startsWith('video/')) return 'served';
    return 'refused';
  } catch {
    return;
  }
}
