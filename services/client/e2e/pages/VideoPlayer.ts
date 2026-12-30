import type { Locator, Page } from '@playwright/test';

import { BasePage } from './BasePage';

export class VideoPlayer extends BasePage {
  readonly video: Locator;
  readonly poster: Locator;
  readonly preview: Locator;
  readonly play: Locator;
  readonly pause: Locator;
  readonly seek: Locator;
  readonly volume: Locator;
  readonly mute: Locator;
  readonly unmute: Locator;
  readonly enter: Locator;
  readonly exit: Locator;
  readonly download: Locator;
  readonly gone: Locator;

  constructor(page: Page, id: string) {
    super(page);

    this.video = page.locator('video');
    this.poster = page
      .locator(`img[src*="${id}.webp"]`)
      .filter({ visible: true })
      .first();
    this.preview = page
      .locator(`img[src*="${id}.webp"][src*="width=1600"]`)
      .filter({ visible: true })
      .first();
    this.play = this.button('Play');
    this.pause = this.button('Pause');
    this.seek = page.getByRole('slider', { name: 'Seek' });
    this.volume = page.getByRole('slider', { name: 'Volume' });
    this.mute = this.button('Mute');
    this.unmute = this.button('Unmute');
    this.enter = this.button('Enter fullscreen');
    this.exit = this.button('Exit fullscreen');
    this.download = page.getByRole('link', { name: 'Download original' });
    this.gone = page
      .getByRole('alert')
      .filter({ hasText: 'This video is no longer available.' });
  }

  time(text: string) {
    return this.video.locator('xpath=..').getByText(text, { exact: true });
  }

  state() {
    return this.video.evaluate((video: HTMLVideoElement) => ({
      source: video.currentSrc,
      paused: video.paused,
      current: video.currentTime,
      muted: video.muted,
      volume: video.volume,
    }));
  }

  async current() {
    return (await this.state()).current;
  }

  buffers(time: number) {
    return this.video.evaluate(
      (video: HTMLVideoElement, at) =>
        Array.from({ length: video.buffered.length }).some(
          (_, index) =>
            video.buffered.start(index) <= at &&
            at <= video.buffered.end(index),
        ),
      time,
    );
  }

  async value(slider: Locator) {
    return Number(await slider.getAttribute('aria-valuenow'));
  }

  private button(name: string) {
    return this.page.getByRole('button', { name, exact: true });
  }
}
