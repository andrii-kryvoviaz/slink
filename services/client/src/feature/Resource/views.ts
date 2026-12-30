import type { Component } from 'svelte';

import ImageHero from './Image/Hero.svelte';
import ImageSlide from './Image/Slide.svelte';
import VideoHero from './Video/Hero.svelte';
import VideoSlide from './Video/Slide.svelte';
import type { HeroProps, Media, SlideProps } from './types';

interface Views<Item> {
  Slide: Component<SlideProps<Item>>;
  Hero: Component<HeroProps<Item>>;
}

const views: { [Type in keyof Media]: Views<Media[Type]> } = {
  image: { Slide: ImageSlide, Hero: ImageHero },
  video: { Slide: VideoSlide, Hero: VideoHero },
};

export function view<Type extends keyof Media>(
  item: Media[Type] & { type: Type },
): Views<Media[Type]> {
  return views[item.type];
}
