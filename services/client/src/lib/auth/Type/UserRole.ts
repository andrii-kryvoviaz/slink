export const roles = ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_GUEST'] as const;
export type UserRole = (typeof roles)[number];
