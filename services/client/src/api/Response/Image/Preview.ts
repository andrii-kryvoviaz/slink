import { image } from '@slink/api/Response/Resource/ResourceResponse';

export const preview = image.pick({ type: true, description: true }).extend({
  media: image.shape.media.pick({
    fileName: true,
    mimeType: true,
    width: true,
    height: true,
  }),
});
