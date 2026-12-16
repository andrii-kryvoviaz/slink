import { expect, test } from '@e2e/fixtures/auth.fixture';
import { download } from '@e2e/helpers/download';
import { captureListingRequests } from '@e2e/helpers/listingRequests';
import { beforeMount, inert, live } from '@e2e/helpers/ssr';
import { tick } from '@e2e/helpers/time';
import { openers } from '@e2e/pages/MediaFeedPage';

const limits = { page: 12 } as const;

test.describe('Explore view mode', () => {
  test('stacks the next card below a short image while the taller neighbors continue', async ({
    page,
    explorePage,
    layoutControls,
    actor,
  }) => {
    const layout = { width: 1366, height: 900, gutter: 32, pixel: 1 } as const;
    await page.setViewportSize({ width: layout.width, height: layout.height });
    const owner = await actor('masonry');
    const { displayName } = (await owner.users.getMe()).data;
    const images = await page.evaluate(() => {
      const sizes = [
        [800, 1200],
        [800, 1200],
        [1280, 531],
        [1280, 720],
        [1280, 720],
        [1280, 720],
      ];
      return sizes.map(([width, height], index) => {
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d');
        if (!context) throw new Error('Image fixture canvas is unavailable');
        context.fillStyle = `hsl(${index * 50} 65% 45%)`;
        context.fillRect(0, 0, width, height);
        return canvas.toDataURL('image/png').split(',')[1];
      });
    });

    const ids: string[] = [];
    for (const png of images.reverse()) {
      if (ids.length) await tick(owner);
      const bytes = Uint8Array.from(Buffer.from(png, 'base64'));
      const id = await owner.content.uploadImage({
        isPublic: true,
        file: new Blob([bytes], { type: 'image/png' }),
      });
      ids.unshift(id);
    }

    await layoutControls.setSettingCookie(
      'explore',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await expect(explorePage.feedItems).toHaveCount(ids.length);
    await live(page, openers(explorePage.cardFor(ids[0])));

    await expect(async () => {
      const boxes = await Promise.all(
        ids.map((id) => explorePage.cardFor(id).boundingBox()),
      );
      const [left, middle, short, ...rest] = boxes;
      if (!left || !middle || !short)
        throw new Error('Expected three top cards');
      expect(left.x).toBeLessThan(middle.x);
      expect(middle.x).toBeLessThan(short.x);
      expect(Math.abs(left.y - short.y)).toBeLessThanOrEqual(layout.pixel);
      expect(Math.abs(middle.y - short.y)).toBeLessThanOrEqual(layout.pixel);
      const next = rest
        .filter((box) => box && Math.abs(box.x - short.x) <= layout.pixel)
        .sort((a, b) => a!.y - b!.y)[0];
      if (!next) throw new Error('Expected another card in the right column');

      const gap = next.y - short.y - short.height;
      expect(gap, 'space below the short card').toBeGreaterThanOrEqual(0);
      expect(gap, 'space below the short card').toBeLessThanOrEqual(
        layout.gutter,
      );
      expect(next.y, 'top of the next right-column card').toBeLessThan(
        Math.min(left.y + left.height, middle.y + middle.height) -
          layout.gutter,
      );
    }).toPass({ timeout: 5000 });
  });

  test(
    'switching layouts keeps the second page without reloading the feed',
    { tag: '@serial' },
    async ({ page, explorePage, layoutControls, actor }) => {
      const owner = await actor('owner');
      const { displayName } = (await owner.users.getMe()).data;
      for (let i = 0; i <= limits.page; i++) {
        await owner.content.uploadImage({ isPublic: true });
      }

      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode: 'list' }),
      );
      await page.goto(
        `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
      );
      await expect(explorePage.listRows).toHaveCount(limits.page);
      await page.getByRole('button', { name: 'Load More' }).click();
      await expect(explorePage.listRows).toHaveCount(limits.page + 1);
      const ids = await explorePage.rowIds();

      const listings = captureListingRequests(page, '/api/images');
      await explorePage.switchViewMode('Grid');
      await expect(explorePage.listRows).toHaveCount(0);
      await expect(explorePage.cardFor(ids[limits.page])).toBeVisible();

      const { viewport, md } = await page.evaluate(() => ({
        viewport: { width: innerWidth, height: innerHeight },
        md: parseFloat(
          getComputedStyle(document.documentElement).getPropertyValue(
            '--breakpoint-md',
          ),
        ),
      }));
      const sidebar = page.locator('[data-slot="sidebar"][data-state]');
      const columns = () =>
        explorePage.feedItems.evaluateAll(
          (cards) =>
            new Set(
              cards.map((card) =>
                Math.round(card.getBoundingClientRect().left),
              ),
            ).size,
        );
      await page.setViewportSize({ ...viewport, width: md - 1 });
      await expect(sidebar).toBeHidden();
      await expect.poll(columns).toBe(1);
      await expect(explorePage.cardFor(ids[limits.page])).toBeVisible();
      await page.setViewportSize({ ...viewport, width: md });
      await expect(sidebar).toBeVisible();
      await expect.poll(columns).toBe(2);
      await page.setViewportSize(viewport);

      await explorePage.switchViewMode('List');
      await expect(explorePage.listRows).toHaveCount(ids.length);
      expect(await explorePage.rowIds()).toEqual(ids);
      expect(listings).toHaveLength(0);
    },
  );

  test('switching to list renders rows, survives reload, and switches back', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;

    await page.goto(`/explore?search=${displayName}&searchBy=user`);
    await expect(explorePage.cardFor(imageId)).toBeVisible();

    await explorePage.switchViewMode('List');

    await expect(explorePage.rowFor(imageId)).toHaveCount(1);

    await page.reload();
    await expect(explorePage.viewModeOption('List')).toHaveAttribute(
      'aria-checked',
      'true',
    );
    await expect(explorePage.listRows.first()).toBeVisible();

    await explorePage.switchViewMode('Grid');
    await expect(explorePage.listRows).toHaveCount(0);
    await expect(explorePage.cardFor(imageId)).toBeVisible();
  });

  test("list rows load thumbnails for another user's public images", async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;

    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await expect(explorePage.cardFor(imageId)).toBeVisible();

    await explorePage.switchViewMode('List');

    const row = explorePage.rowFor(imageId);
    const thumbnail = row.locator(`img[src*="${imageId}"]`);

    await expect(row).toHaveCount(1);
    await expect
      .poll(() =>
        thumbnail.evaluate(
          (img: HTMLImageElement) => img.complete && img.naturalWidth > 0,
        ),
      )
      .toBe(true);
    await expect(row.getByText('Image unavailable')).toHaveCount(0);
  });

  test('a list cookie paints rows without a click and a row opens the viewer', async ({
    explorePage,
    layoutControls,
    actor,
  }) => {
    const owner = await actor('owner');
    await owner.content.uploadImage({ isPublic: true });

    await layoutControls.setSettingCookie(
      'explore',
      JSON.stringify({ viewMode: 'list' }),
    );

    await explorePage.goto();
    await expect(explorePage.viewModeOption('List')).toHaveAttribute(
      'aria-checked',
      'true',
    );
    await expect(explorePage.listRows.first()).toBeVisible();

    await explorePage.clickUntil(
      explorePage.listRows.first(),
      explorePage.viewer,
    );
    expect(explorePage.currentPost()).toBeTruthy();
  });

  for (const viewMode of ['grid', 'list'] as const) {
    test(`clicking plain description text opens its ${viewMode} post`, async ({
      actor,
      layoutControls,
      explorePage,
      page,
    }) => {
      const owner = await actor('owner');
      const { displayName } = (await owner.users.getMe()).data;
      const id = await owner.content.uploadImage({ isPublic: true });
      const description = 'A plain description';
      await owner.content.updateImage(id, { description });
      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode }),
      );
      await page.goto(
        `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
      );
      const card = explorePage.cardFor(id);
      await live(page, openers(card));
      const text = card.getByText(description, { exact: true });
      await text.scrollIntoViewIfNeeded();
      const box = await text.boundingBox();
      if (!box) throw new Error('Description is not visible');
      await page.mouse.click(box.x + box.height / 2, box.y + box.height / 2);
      await expect(explorePage.viewer).toBeVisible();
      expect(explorePage.currentPost()).toBe(id);
    });

    test(`Enter and Space open the viewer from a focused ${viewMode} item`, async ({
      page,
      explorePage,
      layoutControls,
      actor,
    }) => {
      const owner = await actor('owner');
      const imageId = await owner.content.uploadImage({ isPublic: true });
      const { displayName } = (await owner.users.getMe()).data;
      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode }),
      );
      const url = `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`;
      const card = explorePage.cardFor(imageId);
      const item = openers(card);
      const save = card.getByRole('button', { name: 'Save', exact: true });
      const { fileName } = await owner.content.getImageDetail(imageId);
      const path = `/api/image/public/${fileName}`;
      await beforeMount(page, url, async () => {
        await expect(explorePage.mediaFor(imageId)).toBeVisible();
        await expect(item).toBeVisible();
        await inert(page, item, save);
        await download(card, path);
      });

      await expect(item).toBeVisible();
      await live(page, item, save);
      await download(card, path);
      await expect(explorePage.viewer).toBeHidden();
      for (const key of ['Enter', 'Space']) {
        await item.focus();
        await expect(item).toBeFocused();
        await page.keyboard.press(key);
        await expect(explorePage.viewer).toBeVisible();
        await expect.poll(() => explorePage.currentPost()).toBe(imageId);
        await page.keyboard.press('Escape');
        await expect(explorePage.viewer).toBeHidden();
      }
    });
  }
});
