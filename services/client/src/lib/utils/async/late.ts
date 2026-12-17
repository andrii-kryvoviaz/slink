export const timing = { after: 200, minimum: 400 } as const;

export class Late<T> {
  constructor(readonly promise: Promise<T>) {}
}

export async function within<T>(
  promise: Promise<T>,
  after: number = timing.after,
): Promise<T | Late<T>> {
  let timer: ReturnType<typeof setTimeout> | undefined;
  const late = new Promise<Late<T>>((resolve) => {
    timer = setTimeout(() => resolve(new Late(promise)), after);
  });
  try {
    return await Promise.race([promise, late]);
  } finally {
    clearTimeout(timer);
  }
}
