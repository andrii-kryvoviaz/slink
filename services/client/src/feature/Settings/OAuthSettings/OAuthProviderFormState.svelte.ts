import { ApiClient } from '@slink/api';
import { onDestroy } from 'svelte';

import { invalidate } from '$app/navigation';

import { ValidationException } from '@slink/api/Exceptions';
import type {
  OAuthProviderDetails,
  OAuthProviderFormData,
  ProviderUpdate,
} from '@slink/api/Resources/OAuthResource';

import { type OAuthProvider, OAuthProviderConfig } from '@slink/lib/auth/oauth';
import { mutation } from '@slink/lib/state/core/mutation.svelte';

import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

function initial(provider?: OAuthProviderDetails): OAuthProviderFormData {
  return {
    name: provider?.name ?? '',
    slug: provider?.slug ?? '',
    type: 'oidc',
    clientId: provider?.clientId ?? '',
    clientSecret: '',
    discoveryUrl: provider?.discoveryUrl ?? '',
    scopes: '',
    enabled: provider?.enabled ?? true,
    registrationPolicy: provider?.registrationPolicy ?? 'inherit',
    approvalPolicy: provider?.approvalPolicy ?? 'inherit',
  };
}

export class OAuthProviderFormState {
  private active = true;
  private validation = $state<Record<string, string>>({});
  constructor() {
    onDestroy(() => {
      this.active = false;
    });
  }
  get errors() {
    return this.validation;
  }
  get isSubmitting() {
    return this._create.pending || this._update.pending;
  }
  private setErrors(errors: Record<string, string>) {
    this.validation = errors;
  }

  private _editingProvider: OAuthProviderDetails | null = $state(null);
  private _preset: OAuthProvider = $state(
    OAuthProviderConfig.resolve('custom'),
  );
  fields = $state(initial());

  private _create = mutation(
    (_signal: AbortSignal, data: OAuthProviderFormData) =>
      ApiClient.oauth.create(data),
    {
      success: async () => {
        await invalidate('app:sso-providers');
        await invalidate('app:settings');
      },
    },
  );
  private _update = mutation(
    (_signal: AbortSignal, id: string, data: ProviderUpdate) =>
      ApiClient.oauth.update(id, data),
    {
      key: (id) => id,
      success: async () => {
        await invalidate('app:sso-providers');
        await invalidate('app:settings');
      },
    },
  );

  readonly isEditMode: boolean = $derived(this._editingProvider !== null);
  readonly showDiscoveryUrl: boolean = $derived(
    this._preset.fields.includes('discoveryUrl'),
  );

  get provider(): OAuthProvider {
    return this._preset;
  }

  get editingProvider() {
    return this._editingProvider;
  }

  initialize(provider?: OAuthProviderDetails) {
    if (this.isSubmitting) return;
    this._editingProvider = provider ?? null;
    const slug = provider?.slug ?? 'custom';
    this._preset = OAuthProviderConfig.resolve(
      OAuthProviderConfig.hasPreset(slug) ? slug : 'custom',
    );
    this.fields = initial(provider);
    this.setErrors({});
  }

  selectProvider(slug: string) {
    if (this.isSubmitting) return;
    this._preset = OAuthProviderConfig.resolve(slug);
    this.fields = initial();
    if (!this._preset.isCustom) {
      this.fields.name = this._preset.name;
      this.fields.discoveryUrl = this._preset.discoveryUrl;
    }
  }

  private handleValidationError(error: ValidationException) {
    this.validation = Object.fromEntries(
      error.violations.map(({ property, message }) => [property, message]),
    );
    const hasInlineErrors = error.violations.some((v) =>
      this._preset.fields.some((field) => field === v.property),
    );
    if (!hasInlineErrors) {
      error.violations.forEach((v) => toast.error(v.message));
    }
  }

  async submit(): Promise<boolean> {
    if (!this._preset.slug) return false;

    const slug = this._preset.isCustom ? this.fields.slug : this._preset.slug;
    const name = this._preset.isCustom ? this.fields.name : this._preset.name;

    const data: OAuthProviderFormData = {
      ...this.fields,
      name,
      slug,
      discoveryUrl: this.fields.discoveryUrl || this._preset.discoveryUrl || '',
      scopes: this._preset.scopes,
    };

    const isEditing = !!this._editingProvider;

    this.validation = {};
    try {
      if (this._editingProvider)
        await this._update(this._editingProvider.id, data);
      else await this._create(data);
      if (!this.active || !this._create.active) return false;
      toast.success(isEditing ? 'Provider updated' : 'Provider created');
      return true;
    } catch (error) {
      if (!this.active || !this._create.active) return false;
      if (error instanceof ValidationException)
        this.handleValidationError(error);
      else if (error instanceof Error) printErrorsAsToastMessage(error);
      return false;
    }
  }
}
