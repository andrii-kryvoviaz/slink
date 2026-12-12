import { ApiClient } from '@slink/api';

import { ValidationException } from '@slink/api/Exceptions';
import { ReactiveState } from '@slink/api/ReactiveState';
import type {
  OAuthProviderDetails,
  OAuthProviderFormData,
  ProviderUpdate,
} from '@slink/api/Resources/OAuthResource';

import { type OAuthProvider, OAuthProviderConfig } from '@slink/lib/auth/oauth';
import { AbstractFormState } from '@slink/lib/state/core/AbstractFormState.svelte';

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

export class OAuthProviderFormState extends AbstractFormState<void> {
  private _editingProvider: OAuthProviderDetails | null = $state(null);
  private _preset: OAuthProvider = $state(
    OAuthProviderConfig.resolve('custom'),
  );
  fields = $state(initial());

  private _create = ReactiveState<void>((data: OAuthProviderFormData) =>
    ApiClient.oauth.create(data),
  );
  private _update = ReactiveState<void>((id: string, data: ProviderUpdate) =>
    ApiClient.oauth.update(id, data),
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
    this._editingProvider = provider ?? null;
    const slug = provider?.slug ?? 'custom';
    this._preset = OAuthProviderConfig.resolve(
      OAuthProviderConfig.hasPreset(slug) ? slug : 'custom',
    );
    this.fields = initial(provider);
    this.setErrors({});
  }

  selectProvider(slug: string) {
    this._preset = OAuthProviderConfig.resolve(slug);
    this.fields = initial();
    if (!this._preset.isCustom) {
      this.fields.name = this._preset.name;
      this.fields.discoveryUrl = this._preset.discoveryUrl;
    }
  }

  protected override handleValidationError(error: ValidationException) {
    super.handleValidationError(error);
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

    const result = this._editingProvider
      ? await this.runSubmit(this._update, this._editingProvider.id, data)
      : await this.runSubmit(this._create, data);

    if (result) {
      toast.success(isEditing ? 'Provider updated' : 'Provider created');
    }

    return result;
  }
}
