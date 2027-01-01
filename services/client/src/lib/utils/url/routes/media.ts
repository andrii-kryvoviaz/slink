import { createRoute } from '@slink/utils/url/routing';

export const mediaRoutes = {
  view: createRoute((fileName: string) => `/media/${fileName}`),
  poster: createRoute((id: string) => `/media/${id}.webp`),
  info: createRoute((id: string) => `/info/${id}`),
  short: createRoute((shortCode: string) => `/i/${shortCode}`),
};
