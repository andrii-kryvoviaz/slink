import { type Locator, type Page, expect } from '@playwright/test';

import { BasePage } from './BasePage';
import { LayoutControls } from './LayoutControls';

export class HistoryPage extends BasePage {
  static readonly URL = '/history';

  readonly gridCards = this.page
    .locator('article')
    .filter({ has: this.page.locator('a[href^="/info/"]') });
  readonly selectCheckboxes = this.page.getByRole('button', {
    name: 'Select media',
  });
  readonly deselectCheckboxes = this.page.getByRole('button', {
    name: 'Deselect media',
  });
  readonly columnsSelect = this.page
    .getByRole('combobox')
    .filter({ hasText: /^\s*Columns\s*$/ });
  readonly actionBar = this.page
    .locator('div')
    .filter({
      has: this.page.getByRole('button', {
        name: /^(Select all|Deselect all)$/,
      }),
    })
    .last();

  constructor(page: Page) {
    super(page);
  }

  get heading() {
    return this.page.getByRole('heading', { name: 'Upload History' });
  }

  get loadMoreButton() {
    return this.page.getByRole('button', { name: 'View More' });
  }

  get deleteButton() {
    return this.actionBar
      .getByRole('button', { name: 'Delete', exact: true })
      .first();
  }

  async goto() {
    await this.page.goto(HistoryPage.URL);
  }

  async useGridView() {
    await this.useView('grid');
  }

  async useListView() {
    await this.useView('list');
  }

  async useTableView() {
    await this.useView('table');
  }

  private async useView(viewMode: 'grid' | 'list' | 'table') {
    await new LayoutControls(this.page).setSettingCookie(
      'history',
      JSON.stringify({ viewMode }),
    );
  }

  async selectImages(count: number) {
    await this.gridCards.first().waitFor({ state: 'visible' });
    for (let index = 0; index < count; index++) {
      const card = this.gridCards.nth(index);
      const checkbox = card
        .getByRole('button', {
          name: /^(Select media|Deselect media)$/,
        })
        .first();

      await expect(async () => {
        await checkbox.click();
        await expect(checkbox).toHaveAttribute('aria-label', 'Deselect media', {
          timeout: 1000,
        });
      }).toPass({ timeout: 15000 });
    }
  }

  confirmDeleteButton(count: number) {
    const items = count === 1 ? 'item' : 'items';
    return this.page
      .locator('[data-slot="popover-content"]')
      .filter({
        has: this.page.getByRole('heading', {
          name: `Delete (${count} ${items})`,
          exact: true,
        }),
      })
      .getByRole('button', { name: 'Delete Media', exact: true });
  }

  async selectCards(...ids: string[]) {
    await this.page.locator('#svelte-announcer').waitFor({ state: 'attached' });
    for (const id of ids) {
      const card = this.cardFor(id);
      await card
        .getByRole('button', { name: 'Select media', exact: true })
        .click();
      await expect(
        card.getByRole('button', { name: 'Deselect media', exact: true }),
      ).toBeVisible();
    }
  }

  async batchDelete(count: number) {
    await this.deleteButton.click();
    const confirm = this.confirmDeleteButton(count);
    await confirm.waitFor({ state: 'visible' });
    await confirm.click();
  }

  async visibleImageIds(): Promise<string[]> {
    const hrefs = await this.gridCards
      .locator('a[href^="/info/"]')
      .evaluateAll((links) =>
        links.map((link) => link.getAttribute('href') ?? ''),
      );

    return [...new Set(hrefs.map((href) => href.replace('/info/', '')))];
  }

  infoLink(id: string) {
    return this.page.locator(`a[href="/info/${id}"]`).first();
  }

  cardFor(id: string) {
    return this.infoLink(id).locator('xpath=ancestor::article[1]');
  }

  async deleteSingle(id: string) {
    const card = this.cardFor(id);
    await card.waitFor({ state: 'visible' });

    const confirm = this.page
      .getByRole('button', { name: 'Delete Media', exact: true })
      .last();

    await expect(async () => {
      await this.openDeleteMenu(card);
      await expect(confirm).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 15000 });

    await confirm.click();
  }

  private async openDeleteMenu(card: Locator) {
    await card.hover();

    const directDelete = card.locator(
      'button[aria-label="Delete media"]:visible',
    );
    if ((await directDelete.count()) > 0) {
      await directDelete.first().click();
      return;
    }

    await card
      .locator('button[aria-label="Media actions"]:visible')
      .first()
      .click();
    await this.page
      .getByRole('menuitem', { name: 'Delete media' })
      .first()
      .click();
  }

  async copyImageContent(id: string) {
    await this.copyAs(id, 'Image Content');
  }

  async copyAs(id: string, format: string) {
    const item = await this.openCopyMenu(id, format);
    await item.click();
  }

  async openCopyMenu(id: string, format: string) {
    const card = this.cardFor(id);
    await card.waitFor({ state: 'visible' });

    const caret = card
      .locator('button[aria-label="Copy link options"]:visible')
      .first();
    const formatItem = this.page
      .getByRole('menuitem', { name: format })
      .filter({ visible: true })
      .first();

    await expect(async () => {
      await card.hover();
      await caret.click();
      await expect(formatItem).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 15000 });

    return formatItem;
  }

  async openOverflowCopy(id: string, format: string) {
    const card = this.cardFor(id);
    await card.waitFor({ state: 'visible' });

    const overflow = card
      .locator('button[aria-label="Media actions"]:visible')
      .first();
    const copy = this.page.getByRole('menuitem', { name: 'Copy link' });
    const formatItem = this.page.getByRole('menuitem', { name: format });

    await expect(async () => {
      await overflow.click({ timeout: 1000 });
      await copy.click({ timeout: 1000 });
      await expect(formatItem).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 15000 });
  }

  tableCopyLinkButton(id: string) {
    return this.tableRowFor(id)
      .getByLabel('Copy link', { exact: true })
      .filter({ visible: true });
  }

  async clipboardImageTypes(): Promise<string[]> {
    return this.page.evaluate(async () => {
      const items = await navigator.clipboard.read();
      return items.flatMap((item) => [...item.types]);
    });
  }

  get tableRows() {
    return this.page.getByRole('table').locator('tbody tr');
  }

  tableRowFor(id: string) {
    return this.tableRows.filter({
      has: this.page.locator(`a[href="/info/${id}"]`),
    });
  }

  async visibleTableImageIds(): Promise<string[]> {
    const hrefs = await this.tableRows.evaluateAll((rows) =>
      rows.map(
        (row) =>
          row.querySelector('a[href^="/info/"]')?.getAttribute('href') ?? '',
      ),
    );

    return hrefs.map((href) => href.replace('/info/', ''));
  }

  async deleteTableRow(id: string) {
    const row = this.tableRowFor(id);
    await row.waitFor({ state: 'visible' });

    const confirm = this.page
      .getByRole('button', { name: 'Delete Media', exact: true })
      .last();

    await expect(async () => {
      await this.openDeleteMenu(row);
      await expect(confirm).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 15000 });

    await confirm.click();
  }

  get tablePagination() {
    return this.page
      .locator('main div', {
        has: this.page
          .getByRole('combobox')
          .filter({ hasText: /^\s*Limit\s+\d+\s*$/ }),
      })
      .last();
  }

  pageSizeButton(pageSize: number) {
    return this.tablePagination
      .getByRole('combobox')
      .filter({ hasText: new RegExp(`^\\s*Limit\\s+${pageSize}\\s*$`) });
  }

  get nextTablePageButton() {
    return this.page.locator('button[title="Next page"]');
  }

  get prevTablePageButton() {
    return this.page.locator('button[title="Previous page"]');
  }

  get currentTablePageButton() {
    return this.page.locator('button[aria-label^="Current page "]');
  }

  async tableCurrentPageNumber(): Promise<number> {
    const label = await this.currentTablePageButton.getAttribute('aria-label');
    return Number((label ?? '').replace('Current page ', '').trim());
  }

  async goToNextTablePage() {
    await this.turnTablePage(this.nextTablePageButton);
  }

  async goToPrevTablePage() {
    await this.turnTablePage(this.prevTablePageButton);
  }

  private async turnTablePage(button: Locator) {
    const [firstBefore] = await this.visibleTableImageIds();
    await button.click();
    await expect
      .poll(async () => (await this.visibleTableImageIds())[0], {
        timeout: 15000,
      })
      .not.toBe(firstBefore);
  }

  async selectTableRows(ids: string[]) {
    for (const id of ids) {
      await this.tableRowFor(id).getByRole('checkbox').click();
    }
    await expect(
      this.actionBar.getByText(`${ids.length} selected`, { exact: true }),
    ).toBeVisible();
  }

  private popoverTrigger(name: string) {
    return this.actionBar
      .locator('[data-slot="popover-trigger"]')
      .filter({ hasText: name });
  }

  private async openPicker(triggerName: string, overlayTitle: string) {
    await this.popoverTrigger(triggerName).click();

    const overlay = this.pickerOverlay(overlayTitle);
    await expect(overlay).toBeVisible();

    return overlay;
  }

  private async applyPicker(
    triggerName: string,
    overlayTitle: string,
    itemName: string,
  ) {
    const overlay = await this.openPicker(triggerName, overlayTitle);

    const item = overlay.getByRole('button', { name: itemName });
    const apply = overlay.getByRole('button', { name: 'Apply' });

    await expect(async () => {
      await item.click();
      await expect(apply).toBeEnabled({ timeout: 1000 });
    }).toPass({ timeout: 15000 });

    await apply.click();
    await expect(overlay).toBeHidden({ timeout: 15000 });
  }

  async reassignCollection(name: string) {
    await this.applyPicker('Collection', 'Add to Collection', name);
  }

  async reassignTag(name: string) {
    await this.applyPicker('Tag', 'Assign Tags', name);
  }

  get tagPicker() {
    return this.pickerOverlay('Assign Tags');
  }

  get tagPickerSearchInput() {
    return this.tagPicker.getByPlaceholder('Search');
  }

  get tagPickerApplyButton() {
    return this.tagPicker.getByRole('button', { name: 'Apply' });
  }

  tagPickerItem(name: string) {
    return this.pickerItem(this.tagPicker, name);
  }

  get rowTagPicker() {
    return this.pickerOverlay('Manage tags');
  }

  get rowTagSearchInput() {
    return this.rowTagPicker.getByPlaceholder('Search');
  }

  rowTagPickerItem(name: string) {
    return this.pickerItem(this.rowTagPicker, name);
  }

  tableRowTagLink(id: string, name: string) {
    return this.tableRowFor(id).getByRole('link', { name, exact: true });
  }

  async searchRowTags(id: string, term: string) {
    const row = this.tableRowFor(id);
    await row.waitFor({ state: 'visible' });

    await expect(async () => {
      await row.hover();
      await row
        .locator('button[aria-label="Media actions"]:visible')
        .first()
        .click();
      await this.page.getByRole('menuitem', { name: 'Manage tags' }).click();
      await expect(this.rowTagSearchInput).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 15000 });

    await this.rowTagSearchInput.fill(term);
  }

  async searchTagPicker(term: string) {
    if (await this.tagPicker.isHidden()) {
      await this.openPicker('Tag', 'Assign Tags');
    }

    await expect(this.tagPickerSearchInput).toBeVisible();
    await this.tagPickerSearchInput.fill(term);
  }

  async applyTagPicker() {
    await expect(this.tagPickerApplyButton).toBeEnabled();
    await this.tagPickerApplyButton.click();
    await expect(this.tagPicker).toBeHidden({ timeout: 15000 });
  }

  get collectionPicker() {
    return this.pickerOverlay('Add to Collection');
  }

  get collectionPickerSearchInput() {
    return this.collectionPicker.getByPlaceholder('Search');
  }

  get collectionPickerApplyButton() {
    return this.collectionPicker.getByRole('button', { name: 'Apply' });
  }

  collectionPickerItem(name: string) {
    return this.collectionPicker.getByRole('button', { name, exact: true });
  }

  async openCollectionPicker() {
    if (await this.collectionPicker.isHidden()) {
      await this.openPicker('Collection', 'Add to Collection');
    }

    await expect(this.collectionPickerSearchInput).toBeVisible();
  }

  async searchCollectionPicker(term: string) {
    await this.openCollectionPicker();
    await this.collectionPickerSearchInput.fill(term);
  }

  async applyCollectionPicker() {
    await expect(this.collectionPickerApplyButton).toBeEnabled();
    await this.collectionPickerApplyButton.click();
    await expect(this.collectionPicker).toBeHidden({ timeout: 15000 });
  }

  async searchRowCollections(id: string, term: string) {
    const row = this.tableRowFor(id);
    await row.waitFor({ state: 'visible' });

    await expect(async () => {
      await row.hover();
      await row
        .locator('button[aria-label="Media actions"]:visible')
        .first()
        .click();
      await this.page
        .getByRole('menuitem', { name: 'Add to collection' })
        .click();
      await expect(this.collectionPickerSearchInput).toBeVisible({
        timeout: 1000,
      });
    }).toPass({ timeout: 15000 });

    await this.collectionPickerSearchInput.fill(term);
  }

  openVisibility() {
    return this.openPicker('Visibility', 'Change Visibility');
  }

  async setVisibility(target: 'public' | 'private') {
    const overlay = await this.openVisibility();

    const label = target === 'public' ? 'Make Public' : 'Make Private';
    await overlay.getByRole('button', { name: label }).click();
    await expect(overlay).toBeHidden({ timeout: 15000 });
  }

  collectionBadgeIn(scope: Locator, collectionId: string) {
    return scope.locator(`a[href="/collection/${collectionId}"]`);
  }

  tagBadgeIn(scope: Locator, tagName: string) {
    return scope.locator('a[href*="tagIds="]').filter({ hasText: tagName });
  }
}
