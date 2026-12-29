import type { GlobalSettings } from '@slink/lib/settings/Type/GlobalSettings';
import type { MediaFormatOption } from '@slink/lib/settings/Type/MediaFormat';

export type Input = {
  readonly saved: GlobalSettings;
  readonly defaults: Partial<GlobalSettings>;
  readonly formats: MediaFormatOption[];
  readonly videoFormats: MediaFormatOption[];
};
