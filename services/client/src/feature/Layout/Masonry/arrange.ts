export function arrange(heights: number[], columns: number, gap: number) {
  if (columns < 1) return [];

  const bottoms = Array<number>(columns).fill(0);
  return heights.map((height) => {
    const lane = bottoms.indexOf(Math.min(...bottoms));
    const position = {
      area: `1 / min(var(--columns), ${lane + 1})`,
      offset: `${bottoms[lane]}px`,
    };
    bottoms[lane] += height + gap;
    return position;
  });
}
