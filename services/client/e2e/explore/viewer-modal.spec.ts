import { expect, test } from '../fixtures/auth.fixture';
import {
  SseRecorder,
  isAdded,
  isRemoved,
  mentions,
} from '../helpers/SseRecorder';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { beforeMount, inert, live } from '../helpers/ssr';
import { CommentSection } from '../pages/CommentSection';
import { openers } from '../pages/MediaFeedPage';

const limits = { posts: 4, slides: 3, churn: 5 } as const;
const timing = { wheel: 600 } as const;
const TOPIC = 'public-feed';

test.describe('Explore viewer modal', () => {
  let ownerFeedUrl: string;
  let imageIds: string[];

  test.beforeAll(async () => {
    const owner = await provisionUser(unique('viewer'));
    imageIds = [];
    for (let index = 0; index < limits.posts; index++) {
      imageIds.push(await owner.content.uploadImage({ isPublic: true }));
    }
    const { displayName } = (await owner.users.getMe()).data;
    ownerFeedUrl = `/explore?search=${displayName}&searchBy=user`;
  });

  test.beforeEach(async ({ page }) => {
    await page.goto(ownerFeedUrl);
  });

  test.describe('Touch navigation', () => {
    test.use({ hasTouch: true, viewport: { width: 390, height: 844 } });

    test('swiping up then down returns to the original post', async ({
      page,
      explorePage,
    }) => {
      await page.emulateMedia({ reducedMotion: 'reduce' });
      await openers(explorePage.feedItems.first()).tap();
      await expect(explorePage.viewer).toBeVisible();
      const first = explorePage.currentPost();
      expect(first).not.toBeNull();

      const session = await page.context().newCDPSession(page);
      const swipe = async (start: number, end: number) => {
        await session.send('Input.dispatchTouchEvent', {
          type: 'touchStart',
          touchPoints: [{ x: 180, y: start }],
        });
        await session.send('Input.dispatchTouchEvent', {
          type: 'touchMove',
          touchPoints: [{ x: 180, y: end }],
        });
        await session.send('Input.dispatchTouchEvent', {
          type: 'touchEnd',
          touchPoints: [],
        });
      };

      await swipe(240, 90);
      await expect.poll(() => explorePage.currentPost()).not.toBe(first);
      await swipe(90, 240);
      await expect.poll(() => explorePage.currentPost()).toBe(first);
      await session.detach();
    });
  });

  test('moving to another post clears only the comment and keeps the feed position', async ({
    api,
    explorePage,
    page,
    layoutControls,
  }) => {
    await layoutControls.setSettingCookie(
      'explore',
      JSON.stringify({ viewMode: 'list' }),
    );
    await page.setViewportSize({ width: 1100, height: 360 });
    await page.goto(ownerFeedUrl);
    await expect(explorePage.listRows).toHaveCount(limits.posts);
    const [first, next] = await explorePage.rowIds();
    const comment = await api.content.createComment(first, 'Read this reply');
    const link = `${ownerFeedUrl}&post=${first}&comment=${comment}#feed`;
    await page.goto(link);
    await expect(explorePage.viewerClose).toBeFocused();
    await expect(page).toHaveURL(link);
    const feed = page
      .locator('[data-slot="scroll-area-viewport"]')
      .filter({
        has: page.locator('[data-slot="media-card"]'),
      })
      .first();
    const offset = await feed.evaluate((node) => {
      node.scrollTop = node.scrollHeight;
      return node.scrollTop;
    });
    expect(offset).toBeGreaterThan(0);
    await explorePage.viewerNext.click();
    await expect(page).toHaveURL(`${ownerFeedUrl}&post=${next}#feed`);
    await explorePage.closeViewer();
    await expect(page).toHaveURL(`${ownerFeedUrl}#feed`);
    await expect(feed).toHaveJSProperty('scrollTop', offset);
  });

  test('opens, navigates with buttons, and closes', async ({ explorePage }) => {
    await explorePage.feedItems.first().waitFor({ state: 'visible' });

    await explorePage.openFirstItem();
    await expect(explorePage.viewer).toBeVisible();

    const initialPost = new URL(explorePage.page.url()).searchParams.get(
      'post',
    );
    expect(initialPost).not.toBeNull();

    await explorePage.nextItem();
    await expect
      .poll(() => new URL(explorePage.page.url()).searchParams.get('post'))
      .not.toBe(initialPost);

    const nextPost = new URL(explorePage.page.url()).searchParams.get('post');

    await explorePage.prevItem();
    await expect
      .poll(() => new URL(explorePage.page.url()).searchParams.get('post'))
      .not.toBe(nextPost);

    await expect(explorePage.viewer.locator(':focus')).toHaveCount(1);
    await explorePage.pressArrow('ArrowRight');
    await expect.poll(() => explorePage.currentPost()).toBe(nextPost);

    await explorePage.closeViewer();
    await expect(explorePage.viewer).toBeHidden();
  });

  test('Escape and saving preserve the draft and keyboard navigation', async ({
    explorePage,
    page,
  }) => {
    await explorePage.openFirstItem();
    const imageId = explorePage.currentPost();
    if (!imageId) throw new Error('Expected an open post');
    const { input, root } = new CommentSection(page, imageId);
    await input.fill('Unfinished');
    await input.press('Escape');
    await expect(input).toBeFocused();
    await page.keyboard.insertText(' comment');
    await expect(input).toHaveValue('Unfinished comment');
    const toolbar = root.getByRole('toolbar');
    await toolbar
      .getByRole('button', { name: 'Save', exact: true })
      .press('Enter');
    await expect(
      toolbar.getByRole('button', { name: 'Remove bookmark', pressed: true }),
    ).toBeEnabled();
    await expect(input).toHaveValue('Unfinished comment');
    await expect(explorePage.viewer).toBeVisible();
    expect(explorePage.currentPost()).toBe(imageId);

    await page.keyboard.press('ArrowDown');
    await expect.poll(() => explorePage.currentPost()).not.toBe(imageId);
    await expect(explorePage.viewer.locator(':focus')).toHaveCount(1);
  });

  test('navigates with down/up arrow keys, matching left/right, and closes with Escape', async ({
    explorePage,
  }) => {
    await expect(explorePage.feedItems).toHaveCount(limits.posts);
    const slides = explorePage.viewer.locator('[data-post-id]');
    const opener = openers(explorePage.feedItems.first());
    await live(explorePage.page, opener);
    await opener.press('Enter');
    await expect(explorePage.viewerClose).toBeFocused();
    const postN = explorePage.currentPost();

    await explorePage.pressArrow('ArrowRight');
    const postN1 = explorePage.currentPost();
    expect(postN1).not.toBe(postN);

    await explorePage.pressArrow('ArrowDown');
    const postN2 = explorePage.currentPost();
    expect(postN2).not.toBe(postN1);
    expect(postN2).not.toBe(postN);
    await expect(slides).toHaveCount(limits.slides);
    await expect(
      explorePage.viewer.locator(`[data-post-id="${postN}"]`),
    ).toHaveCount(0);

    await explorePage.pressArrow('ArrowLeft');
    await expect.poll(() => explorePage.currentPost()).toBe(postN1);

    await explorePage.pressArrow('ArrowUp');
    await expect.poll(() => explorePage.currentPost()).toBe(postN);

    await explorePage.page.keyboard.press('Escape');
    await expect(explorePage.viewer).toBeHidden();
    await expect(opener).toBeFocused();
  });

  test('arrow keys keep moving between posts after a click on the image', async ({
    explorePage,
  }) => {
    await explorePage.openFirstItem();
    await expect(explorePage.viewerClose).toBeFocused();
    const first = explorePage.currentPost();

    await explorePage.viewer
      .locator('[data-post-id][aria-current="true"] img')
      .first()
      .click();

    await explorePage.pressArrow('ArrowDown');
    expect(explorePage.currentPost()).not.toBe(first);
    await explorePage.pressArrow('ArrowUp');
    expect(explorePage.currentPost()).toBe(first);
  });

  test('a second arrow during a slide does not skip the incoming post', async ({
    page,
    explorePage,
  }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await explorePage.openFirstItem();
    await expect(explorePage.viewerClose).toBeFocused();
    const incoming = explorePage.viewer.locator('[data-post-id]').nth(1);
    const id = await incoming.getAttribute('data-post-id');

    const repeat = page.waitForFunction((id) => {
      const post = document.querySelector(`[data-post-id="${id}"]`);
      if (!post || !document.activeElement) return false;
      const { top } = post.getBoundingClientRect();
      if (top <= 0 || top >= window.innerHeight) return false;
      document.activeElement.dispatchEvent(
        new KeyboardEvent('keydown', {
          key: 'ArrowDown',
          repeat: true,
          bubbles: true,
          cancelable: true,
        }),
      );
      return true;
    }, id);
    await page.keyboard.press('ArrowDown');
    await repeat;

    await expect(incoming).toBeInViewport({ ratio: 1 });
    expect(explorePage.currentPost()).toBe(id);
  });

  test('wheel navigation ignores small movements and repeated gestures during cooldown', async ({
    page,
    explorePage,
  }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await explorePage.openFirstItem();
    const first = explorePage.currentPost();
    const wheel = (deltaY: number) =>
      explorePage.viewer.dispatchEvent('wheel', { deltaY });
    await page.clock.install({ time: new Date('2026-01-01T00:00:00Z') });
    await page.clock.pauseAt(new Date('2026-01-01T01:00:00Z'));

    await wheel(50);
    expect(explorePage.currentPost()).toBe(first);
    await wheel(51);
    await expect.poll(() => explorePage.currentPost()).not.toBe(first);
    const second = explorePage.currentPost();

    await page.clock.fastForward(timing.wheel - 1);
    await wheel(-51);
    expect(explorePage.currentPost()).toBe(second);
    await page.clock.fastForward(1);
    await wheel(-51);
    await expect.poll(() => explorePage.currentPost()).toBe(first);
  });

  test('keeps the chosen image attached and opens it across hydration', async ({
    page,
    explorePage,
  }) => {
    const clicked = Promise.withResolvers<string>();
    await beforeMount(page, ownerFeedUrl, async () => {
      const second = explorePage.feedItems.nth(1);
      const src = await second
        .locator('img[src*="/image/"]')
        .getAttribute('src');
      const id = imageIds.find((image) => src?.includes(image));
      if (!id) throw new Error('Expected the second server-rendered image');

      const button = openers(explorePage.cardFor(id));
      await inert(page, button);
      const original = await button.elementHandle();
      clicked.resolve(
        button.click().then(async () => {
          expect(await original.evaluate((node) => node.isConnected)).toBe(
            true,
          );
          return id;
        }),
      );
      await page.evaluate(() => new Promise<number>(requestAnimationFrame));
    });

    const id = await clicked.promise;
    await live(page);
    await expect(explorePage.viewer).toBeVisible();
    await expect.poll(() => explorePage.currentPost()).toBe(id);
  });
});

test.describe('Explore viewer under live churn', { tag: '@serial' }, () => {
  test('stays open and navigable while public images come and go', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    const kept: string[] = [];
    for (let index = 0; index < limits.slides; index++) {
      kept.push(await owner.content.uploadImage({ isPublic: true }));
    }
    await explorePage.open();
    const sse = new SseRecorder(page);
    await sse.subscribe(TOPIC);
    const cards = kept
      .map((id) => explorePage.cardFor(id))
      .reduce((cards, card) => cards.or(card));
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    await expect(explorePage.feedItems.first()).toBeVisible();
    while ((await cards.count()) < kept.length) {
      const count = await explorePage.feedItems.count();
      await page
        .getByRole('button', { name: 'Load More', exact: true })
        .click();
      await expect
        .poll(() => explorePage.feedItems.count())
        .toBeGreaterThan(count);
    }
    await expect(cards).toHaveCount(kept.length);
    await openers(cards.nth(1)).click();
    await expect(explorePage.viewer).toBeVisible();
    await expect.poll(() => explorePage.currentPost()).not.toBeNull();
    const selected = explorePage.currentPost();
    expect(kept).toContain(selected);
    await expect(explorePage.viewerPrev).toBeEnabled();

    const churned: string[] = [];
    for (let index = 0; index < limits.churn; index++) {
      const id = await owner.content.uploadImage({ isPublic: true });
      await sse.until(TOPIC, isAdded(id), 1);
      await owner.content.deleteImage(id);
      await sse.until(TOPIC, isRemoved(id), 1);
      churned.push(id);
      await expect(explorePage.viewer).toBeVisible();
    }
    await sse.until(TOPIC, mentions(...churned), limits.churn * 2);

    await expect(explorePage.viewer).toBeVisible();
    expect(explorePage.currentPost()).toBe(selected);
    await explorePage.prevItem();
    expect(explorePage.currentPost()).not.toBe(selected);
    await explorePage.nextItem();
    await expect(explorePage.viewer).toBeVisible();
    await expect.poll(() => explorePage.currentPost()).toBe(selected);
  });
});
