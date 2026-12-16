import { ApiClient } from '@slink/api';

import { mutation } from '@slink/lib/state/core/mutation.svelte';

export type Visibility = 'public' | 'private';

export class VisibilityPreferenceState {
  private _visibility: Visibility = $state('private');

  private _update = mutation((_signal, visibility: Visibility) =>
    ApiClient.user.updatePreferences({
      'image.defaultVisibility': visibility,
    }),
  );

  constructor(visibility: Visibility) {
    this._visibility = visibility;
  }

  get visibility(): Visibility {
    return this._visibility;
  }

  get isPublic(): boolean {
    return this._visibility === 'public';
  }

  get isLoading(): boolean {
    return this._update.pending;
  }

  async toggle(): Promise<void> {
    const previous = this._visibility;
    this._visibility = this.isPublic ? 'private' : 'public';

    try {
      await this._update(this._visibility);
    } catch {
      if (this._update.active) this._visibility = previous;
    }
  }
}

export const createVisibilityPreferenceState = (
  visibility: Visibility,
): VisibilityPreferenceState => {
  return new VisibilityPreferenceState(visibility);
};
