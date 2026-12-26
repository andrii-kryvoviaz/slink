import { createRoute } from '@slink/utils/url/routing';

export const collectionRoutes = {
  list: '/collections',
  detail: createRoute((id: string) => `/collection/${id}`),
  download: createRoute((id: string) => `/api/collections/${id}/download`),
};
