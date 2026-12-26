import {
  type APIRequestContext,
  type Locator,
  type Page,
  expect,
} from '@playwright/test';

import { type Gate, gate } from './gate';
import { captureListingRequests } from './listingRequests';

export const thumbnail = (id: string) => new RegExp(`<img[^>]*src="[^"]*${id}`);

const entry = /\/_app\/immutable\/entry\/(start|app)\.[^/]+\.js$/;
const streamed = /\.decode\("Late"/;
const holds = new WeakSet<Page>();
const timing = { render: 15000 } as const;

type Loaded = { ok(): boolean; text(): Promise<string> } | null;

async function inline(url: string, load: () => Promise<Loaded>) {
  let html = '';
  await expect(async () => {
    const response = await load();
    if (!response?.ok()) throw new Error(`Could not load ${url}`);
    html = await response.text();
    expect(html, `${url} streamed its first page`).not.toMatch(streamed);
  }).toPass({ timeout: timing.render });
  return html;
}

export function render(
  page: Page,
  url: string,
  options?: Parameters<Page['goto']>[1],
) {
  return inline(url, () => page.goto(url, options));
}

export function markup(request: APIRequestContext, url: string) {
  return inline(url, () => request.get(url));
}

export async function hold(page: Page): Promise<Gate> {
  const { started, release } = await gate(page, entry, 'GET', {
    every: true,
  });
  holds.add(page);
  return {
    started,
    release: (answer) => {
      holds.delete(page);
      release(answer);
    },
  };
}

export async function visit(page: Page, url: string) {
  if (!holds.has(page)) {
    await render(page, url);
    return;
  }
  const held = page.waitForRequest(entry);
  await render(page, url, { waitUntil: 'domcontentloaded' });
  await held;
}

export async function beforeMount(
  page: Page,
  url: string,
  interact: () => Promise<void>,
) {
  const { release } = await hold(page);
  try {
    await visit(page, url);
    await interact();
  } finally {
    release();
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
  const html = stripSsrComments(await render(page, url));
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
