export const shareRoutes = {
  locked: (shareId: string) => `/share/locked/${encodeURIComponent(shareId)}`,
  unavailable: '/image/unavailable',
  video: (code: string) => `/v/${encodeURIComponent(code)}`,
} as const;
