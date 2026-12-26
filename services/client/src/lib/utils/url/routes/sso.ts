const callback = '/profile/sso/callback';

export const ssoRoutes = {
  callback,
  callbackUrl: (origin: string) => new URL(callback, origin).href,
  link: (id: string) => `/profile/sso/link/${id}`,
  login: (slug: string) => `/profile/sso/login/${slug}`,
};
