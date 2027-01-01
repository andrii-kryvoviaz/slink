import { stages } from '@slink/feature/Video/clip';

import { routes } from '#lib/utils/url/routes/index.js';

import type { VideoItem } from '@slink/api/Response';

import { type Copies, type Linked, text } from '../copies';

async function embed({
  item,
  link,
  alt,
  locked,
}: Linked<VideoItem>): Promise<string> {
  if (await locked()) {
    const anchor = document.createElement('a');
    anchor.href = link;
    anchor.textContent = alt;
    return anchor.outerHTML;
  }

  const original = routes.media.view(item.media.fileName, { absolute: true });
  const attributes = [`src="${original}"`];
  if (stages[item.media.poster].linked) {
    const poster = routes.media.poster(item.id, { absolute: true });
    attributes.push(`poster="${poster}"`);
  }

  return `<video ${attributes.join(' ')} preload="none" controls></video>`;
}

export const copies: Copies<VideoItem> = {
  direct: text(({ link }) => link),
  markdown: text(({ link, alt }) => `[${alt}](${link})`),
  bbcode: text(({ link }) => `[url]${link}[/url]`),
  html: text(embed),
};
