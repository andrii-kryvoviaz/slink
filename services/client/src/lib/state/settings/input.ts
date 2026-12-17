import type { GlobalSettings } from '@slink/lib/settings/Type/GlobalSettings';
import type { MediaFormatOption } from '@slink/lib/settings/Type/MediaFormat';
import { context } from '@slink/lib/state';

export type Input = {
  readonly saved: GlobalSettings;
  readonly defaults: Partial<GlobalSettings>;
  readonly formats: MediaFormatOption[];
};
export const Input = context<Input>();
