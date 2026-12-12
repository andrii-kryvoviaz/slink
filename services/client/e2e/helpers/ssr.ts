import { type Locator, type Page, expect } from '@playwright/test';

import { captureListingRequests } from './listingRequests';

export const thumbnail = (id: string) => new RegExp(`<img[^>]*src="[^"]*${id}`);

export async function beforeMount(
  page: Page,
  url: string,
  interact: () => Promise<void>,
) {
  const entry = /\/_app\/immutable\/entry\/(start|app)\.[^/]+\.js$/;
  const release = Promise.withResolvers<void>();
  await page.route(entry, async (route) => {
    await release.promise;
    await route.continue();
  });
  try {
    const held = page.waitForRequest(entry);
    await page.goto(url, { waitUntil: 'domcontentloaded' });
    await held;
    await interact();
  } finally {
    release.resolve();
  }
  await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
}

const pointer = (control: Locator) =>
  control.evaluate((element) => getComputedStyle(element).pointerEvents);

export async function inert(page: Page, ...controls: Locator[]) {
  await expect(page.locator('html')).not.toHaveAttribute('data-ready');
  for (const control of controls) {
    expect(await pointer(control), control.toString()).toBe('none');
  }
}

export async function live(page: Page, ...controls: Locator[]) {
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  for (const control of controls) {
    await expect
      .poll(() => pointer(control), { message: control.toString() })
      .not.toBe('none');
  }
}

export async function initial(page: Page, url: string, listing?: string) {
  const requests = listing && captureListingRequests(page, listing);
  const response = await page.goto(url);
  if (!response?.ok()) throw new Error(`Could not load ${url}`);
  const html = stripSsrComments(await response.text());
  const main = html.match(/<main\b[^>]*>[\s\S]*?<\/main>/i)?.[0];
  if (!main) throw new Error(`Missing server-rendered main for ${url}`);
  await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
  if (requests) expect(requests).toEqual([]);
  return main;
}

export function stripSsrComments(html: string): string {
  return html.replace(/<!--[\s\S]*?-->/g, '');
}

export function ssrViewModeChecked(html: string, label: string): boolean {
  const buttons = html.match(/<button\b[^>]*role="radio"[^>]*>/g) ?? [];
  const target = buttons.find((tag) => tag.includes(`aria-label="${label}"`));
  return target?.includes('aria-checked="true"') ?? false;
}
