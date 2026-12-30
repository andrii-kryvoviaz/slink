import { video as resource } from '@slink/api/Response/Resource/ResourceResponse';

export const video = resource.pick({ description: true }).extend({
  media: resource.shape.media.pick({
    fileName: true,
    mimeType: true,
    width: true,
    height: true,
    size: true,
    duration: true,
    poster: true,
  }),
});
