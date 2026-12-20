import type { HookId } from './manifest.gen';

export interface HookSettings {
  order: number;
  enabled?: boolean;
}

export const hookSettings: Record<HookId, HookSettings> = {
  'request/wellKnown': { order: 10 },
  'request/responseHeaders': { order: 20 },
  'locals/cookies': { order: 10 },
  'locals/apiClient': { order: 30 },
  'locals/apiProxy': { order: 40 },
  'locals/globalSettings': { order: 50 },
  'locals/gateway': { order: 55 },
  'locals/userPreferences': { order: 60 },
  'locals/uploadPolicy': { order: 70 },
  'locals/accountSettings': { order: 80 },
  'locals/settings': { order: 90 },
  'access/route': { order: 10 },
  'render/shell': { order: 10 },
  'render/locale': { order: 20 },
  'response/linkHeader': { order: 10 },
  'response/htmlCache': { order: 20 },
};
