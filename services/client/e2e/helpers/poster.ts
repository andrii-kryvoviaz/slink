import { type Locator, type Page, expect } from '@playwright/test';

export interface Frame {
  x: number;
  y: number;
  width: number;
  height: number;
}

const limits = { drift: 4, share: 0.1, cover: 0.9 } as const;

export const address = (id: string) => (url: URL) =>
  url.pathname.endsWith(`${id}.webp`);

export function lose(page: Page, id: string) {
  return page.route(address(id), (route) => route.fulfill({ status: 404 }));
}

export const waiting = (scope: Page | Locator) =>
  scope.getByRole('img', { name: 'Preview pending' });

export function frame(tile: Locator, id: string): Promise<Frame> {
  return tile.evaluate((root, id) => {
    let node: Element = root.querySelector(`img[src*="${id}"]`)!;
    const empty = () => {
      const { width, height } = node.getBoundingClientRect();
      return !width || !height;
    };
    while (node !== root && empty()) node = node.parentElement!;

    const box = node.getBoundingClientRect();
    const base = root.getBoundingClientRect();
    return {
      x: box.x - base.x,
      y: box.y - base.y,
      width: box.width,
      height: box.height,
    };
  }, id);
}

export function overlay(
  tile: Locator,
  area: Frame,
  duration: string,
): Promise<{ badges: number; marks: number }> {
  return tile.evaluate(
    (root, { area, duration, limits }) => {
      const base = root.getBoundingClientRect();
      const left = base.x + area.x;
      const top = base.y + area.y;
      const drift = Math.max(
        limits.drift,
        Math.min(area.width, area.height) * limits.share,
      );

      const shown = [...root.querySelectorAll('*')].filter((node) => {
        const { width, height } = node.getBoundingClientRect();
        return (
          width > 0 &&
          height > 0 &&
          node.checkVisibility({
            opacityProperty: true,
            visibilityProperty: true,
          })
        );
      });

      const centre = (node: Element) => {
        const box = node.getBoundingClientRect();
        return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
      };

      const outermost = (nodes: Element[]) =>
        nodes.filter(
          (node) =>
            !nodes.some((other) => other !== node && other.contains(node)),
        ).length;

      const badges = shown.filter((node) => {
        const { x, y } = centre(node);
        return (
          node instanceof HTMLElement &&
          node.innerText.trim() === duration &&
          x > left &&
          x < left + area.width &&
          y > top &&
          y < top + area.height
        );
      });

      const marks = shown.filter((node) => {
        const box = node.getBoundingClientRect();
        const { x, y } = centre(node);
        return (
          !node.matches('img') &&
          !node.querySelector('img') &&
          !node.textContent?.trim() &&
          box.width < area.width * limits.cover &&
          box.height < area.height * limits.cover &&
          Math.abs(x - left - area.width / 2) <= drift &&
          Math.abs(y - top - area.height / 2) <= drift
        );
      });

      return { badges: outermost(badges), marks: outermost(marks) };
    },
    { area, duration, limits },
  );
}

export async function expectTile(
  tile: Locator,
  poster: Locator,
  id: string,
  duration: string,
  badges = 1,
) {
  await poster.scrollIntoViewIfNeeded();
  await expect
    .poll(() => poster.evaluate((node: HTMLImageElement) => node.naturalWidth))
    .toBeGreaterThan(0);
  await tile.page().mouse.move(0, 0);
  const area = await frame(tile, id);
  await expect
    .poll(async () => (await overlay(tile, area, duration)).badges)
    .toBe(badges);
  await expect
    .poll(async () => (await overlay(tile, area, duration)).marks)
    .toBeGreaterThan(0);
}
