import { type Page, expect } from '@playwright/test';

import { type Method, changes } from '../helpers/explore';
import { live } from '../helpers/ssr';
import { BasePage } from './BasePage';

export class CollectionPage extends BasePage {
  readonly publishButton = this.page.getByRole('button', {
    name: /^make public$/i,
  });
  readonly unpublishButton = this.page.getByRole('button', {
    name: /^make private$/i,
  });
  readonly unavailable = this.page.getByText(
    /^(Collection not found|Share unavailable)$/,
  );

  constructor(page: Page) {
    super(page);
  }

  heading(name: string) {
    return this.page.getByRole('heading', { name, exact: true });
  }

  async goto(collectionId: string) {
    await this.page.goto(`/collection/${collectionId}`);
  }

  async publish(collectionId: string) {
    await this.change('POST', collectionId);
    await expect(this.unpublishButton).toBeVisible();
    await expect(this.publishButton).toHaveCount(0);
  }

  async unpublish(collectionId: string) {
    await this.change('DELETE', collectionId);
    await expect(this.publishButton).toBeVisible();
    await expect(this.unpublishButton).toHaveCount(0);
  }

  private async change(method: Method, collectionId: string) {
    const button =
      method === 'POST' ? this.publishButton : this.unpublishButton;
    await expect(button).toBeVisible();
    await live(this.page, button);
    const changed = this.page.waitForResponse((response) =>
      changes(response.request(), method),
    );
    await button.click();
    const response = await changed;
    expect(response.request().postDataJSON()).toEqual({
      resourceIds: [collectionId],
    });
    expect(response.ok()).toBe(true);
  }
}
