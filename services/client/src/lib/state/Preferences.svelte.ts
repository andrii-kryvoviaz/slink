import { ApiClient } from '@slink/api';

import type { UserPreferencesPatch } from '@slink/api/Request/UserRequest';
import { preferences } from '@slink/api/Response/User/UserPreferencesResponse';
import type { UserPreferencesResponse } from '@slink/api/Response/User/UserPreferencesResponse';

import type { UserSettings } from '@slink/lib/settings/UserSettings.svelte';
import { context, signal, use } from '@slink/lib/state';
import { type Payload, mutation } from '@slink/lib/state/core/mutation.svelte';
import { applyLocale } from '@slink/lib/utils/i18n';

export const Input = context<{
  readonly value: UserPreferencesResponse | null;
  readonly settings: UserSettings;
  readonly forced: boolean;
}>();

export class Preferences {
  private readonly input = use(Input);
  private readonly signal = signal();
  private saved = $state.raw<{
    source: UserPreferencesResponse | null;
    patch: UserPreferencesPatch;
  }>();
  private readonly command = mutation(
    async ({ signal, patch }: Payload<{ patch: UserPreferencesPatch }>) => {
      const previous = this.saved;
      this.merge(patch);
      try {
        await ApiClient.user.updatePreferences(patch);
        signal.throwIfAborted();
        await this.commit(patch);
      } catch (error) {
        this.saved = previous;
        throw error;
      }
    },
  );

  readonly value: UserPreferencesResponse = $derived.by(() => {
    const source = this.input.value;
    if (this.saved?.source === source)
      return preferences.parse({ ...source, ...this.saved.patch });
    return preferences.parse(source ?? {});
  });
  get active() {
    return !this.signal.aborted;
  }
  get isPublic() {
    return (
      this.input.forced || this.value['image.defaultVisibility'] === 'public'
    );
  }
  get saving() {
    return this.command.pending;
  }
  private merge(patch: UserPreferencesPatch) {
    const source = this.input.value;
    const previous = this.saved?.source === source ? this.saved.patch : {};
    this.saved = { source, patch: { ...previous, ...patch } };
  }
  async commit(patch: UserPreferencesPatch) {
    if (this.signal.aborted) return;
    this.merge(patch);
    const theme = patch['display.theme'];
    if (theme) this.input.settings.theme = theme;
    const locale = patch['display.language'];
    if (locale && locale !== this.input.settings.locale)
      await applyLocale(locale, this.input.settings, this.signal);
  }
  update(input: UserPreferencesPatch) {
    return this.command({ patch: input });
  }
  async toggleVisibility() {
    if (this.input.forced || this.saving) return;
    try {
      await this.update({
        'image.defaultVisibility': this.isPublic ? 'private' : 'public',
      });
    } catch {}
  }
}
