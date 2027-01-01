import type { Locator, Page } from '@playwright/test';

export const content = (page: Page) =>
  page.locator('[data-slot="sidebar-inset"] > div');

export const nested = (scope: Locator) =>
  scope.locator('button button, button a, a button, a a');
