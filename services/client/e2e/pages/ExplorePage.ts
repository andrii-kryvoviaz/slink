import { type Locator, type Page, expect } from '@playwright/test';

import { items, topic } from '../helpers/explore';
import { MediaFeedPage, openers } from './MediaFeedPage';

const EMPTY_STATE_HEADINGS = {
  'no-results': 'No images found',
  'nothing-shared': 'Nothing shared yet',
} as const;

export class ExplorePage extends MediaFeedPage {
  static readonly URL = '/explore';

  readonly searchInput = this.page.getByPlaceholder(/Search/);
  readonly searchOptionsTrigger = this.page.getByRole('button', {
    name: 'Search options',
  });
  readonly clearSearchButton = this.page.getByRole('button', {
    name: 'Clear',
    exact: true,
  });
  readonly emptyStateClearButton = this.page.getByRole('button', {
    name: 'Clear search',
    exact: true,
  });

  constructor(page: Page) {
    super(page);
  }

  async goto() {
    await this.page.goto(ExplorePage.URL);
  }

  rowIds(): Promise<string[]> {
    return this.listRows.evaluateAll((rows) =>
      rows.map((row) => {
        const image = row.querySelector<HTMLImageElement>(
          'img[src*="/media/"]',
        );
        if (!image) {
          const link = row.querySelector<HTMLAnchorElement>(
            'a[href*="/collection/"]',
          );
          if (!link) throw new Error('Missing Explore thumbnail');
          return new URL(link.href).pathname.split('/').pop() ?? '';
        }
        const file = new URL(image.src).pathname.split('/').pop();
        if (!file) throw new Error('Missing Explore image filename');
        return file.split('.')[0];
      }),
    );
  }

  collectionLink(collectionId: string) {
    return this.page
      .locator(`main a[href$="/collection/${collectionId}"]`)
      .first();
  }

  collectionRow(collectionId: string) {
    return this.listRows.filter({
      has: this.page.locator(`a[href$="/collection/${collectionId}"]`),
    });
  }

  async open() {
    const stream = this.page.waitForResponse(
      (response) => {
        const url = new URL(response.url());
        return (
          url.pathname === '/sse' && url.searchParams.get('topic') === topic
        );
      },
      { timeout: 15000 },
    );
    await this.goto();
    const response = await stream;
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('text/event-stream');
  }

  async search(term: string) {
    const input = this.searchInput.first();
    await input.waitFor({ state: 'visible' });

    const responsePromise = this.page.waitForResponse(
      (response) => {
        const url = new URL(response.url());
        return (
          url.pathname === items && url.searchParams.get('searchTerm') === term
        );
      },
      { timeout: 15000 },
    );
    await input.click();
    await input.fill(term);
    await input.press('Enter');
    await responsePromise;
  }

  async selectSearchBy(option: 'User' | 'Description' | 'Hashtag') {
    await this.searchOptionsTrigger.click();
    const item = this.page.getByRole('menuitem', {
      name: `Search by ${option}`,
    });
    await item.waitFor({ state: 'visible' });
    await item.click();
  }

  emptyState(kind: keyof typeof EMPTY_STATE_HEADINGS) {
    return this.page.getByRole('heading', {
      name: EMPTY_STATE_HEADINGS[kind],
    });
  }

  async openFirstItem() {
    const first = openers(this.feedItems.first());
    await first.waitFor({ state: 'visible' });

    await expect(async () => {
      await first.click();
      await expect(this.viewer).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 15000 });
  }

  async pressArrow(
    direction: 'ArrowRight' | 'ArrowLeft' | 'ArrowDown' | 'ArrowUp',
  ) {
    const before = this.currentPost();
    await expect(async () => {
      await this.page.keyboard.press(direction);
      expect(this.currentPost()).not.toBe(before);
    }).toPass({ timeout: 15000 });
  }

  bookmarkButton(name: 'Save' | 'Remove bookmark' = 'Save') {
    return this.page.getByRole('button', { name }).first();
  }

  async toggleBookmark(button: Locator, expected: 'true' | 'false') {
    await expect(async () => {
      await button.click();
      await expect(button).toHaveAttribute('aria-pressed', expected, {
        timeout: 1000,
      });
    }).toPass({ timeout: 15000 });
  }
}
