import { type Locator, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import { basename } from 'node:path';

export async function download(card: Locator, path: string) {
  const page = card.page();
  const fileName = basename(path);
  const link = card.getByRole('link', { name: 'Download image' });
  await card.hover();
  await expect(link).toHaveAttribute('download', fileName);
  const [file] = await Promise.all([
    page.waitForEvent('download'),
    link.click(),
  ]);
  expect(file.suggestedFilename()).toBe(fileName);
  const original = await page.request.get(path);
  expect(original.ok()).toBe(true);
  expect(original.headers()['content-type']).toMatch(/^image\//);
  expect(await readFile(await file.path())).toEqual(await original.body());
}
