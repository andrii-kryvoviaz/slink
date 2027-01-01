import { authRoutes } from './auth';
import { bookmarkRoutes } from './bookmark';
import { collectionRoutes } from './collection';
import { generalRoutes } from './general';
import { mediaRoutes } from './media';
import { shareRoutes } from './share';
import { ssoRoutes } from './sso';

export { authRoutes } from './auth';
export { bookmarkRoutes } from './bookmark';
export { collectionRoutes } from './collection';
export { generalRoutes } from './general';
export { mediaRoutes } from './media';
export { shareRoutes } from './share';
export { ssoRoutes } from './sso';

export const routes = {
  auth: authRoutes,
  bookmark: bookmarkRoutes,
  collection: collectionRoutes,
  general: generalRoutes,
  media: mediaRoutes,
  share: shareRoutes,
  sso: ssoRoutes,
};
