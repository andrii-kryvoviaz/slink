import { ValidationException } from '@slink/api/Exceptions';
import type {
  OAuthProviderDetails,
  OAuthProviderFormData,
} from '@slink/api/Resources/OAuthResource';

import { type OAuthProvider, OAuthProviderConfig } from '@slink/lib/auth/oauth';
import { use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { failure, ignore, success } from '@slink/lib/state/core/operation';
import { Providers } from '@slink/lib/state/entity';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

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

export interface Input {
  readonly provider?: OAuthProviderDetails;
  readonly preset?: string;
}

export class OAuthProviderFormState {
  private validation = $state<Record<string, string>>({});
  constructor(input: Input) {
    this.initialize(input.provider);
    if (input.preset) this.selectProvider(input.preset);
  }
  get errors() {
    return this.validation;
  }
  get isSubmitting() {
    return this.save.pending;
  }
  private setErrors(errors: Record<string, string>) {
    this.validation = errors;
  }

  private _editingProvider: OAuthProviderDetails | null = $state(null);
  private _preset: OAuthProvider = $state(
    OAuthProviderConfig.resolve('custom'),
  );
  fields = $state(initial());

  private readonly providers = use(Providers);
  private readonly save = mutation(
    async ({ data, id }: { data: OAuthProviderFormData; id?: string }) => {
      if (id) await this.providers.update(id, data);
      else await this.providers.create(data);
    },
  ).pipe(
    ignore(),
    success((_value, { id }) => {
      if (id) {
        toast.success(messages.provider.updated);
        return;
      }
      toast.success(messages.provider.created);
    }),
    failure((error) => {
      if (error instanceof ValidationException)
        this.handleValidationError(error);
      else if (error instanceof Error) printErrorsAsToastMessage(error);
    }),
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

  private handleValidationError(error: ValidationException) {
    this.validation = error.fields;
    const hasInlineErrors = error.violations.some((v) =>
      this._preset.fields.some((field) => field === v.property),
    );
    if (!hasInlineErrors) {
      error.violations.forEach((v) => toast.error(v.message));
    }
  }

  async submit(): Promise<boolean> {
    if (!this._preset.slug) return false;

    let slug: string;
    let name: string;
    if (this._preset.isCustom) {
      slug = this.fields.slug;
      name = this.fields.name;
    } else {
      slug = this._preset.slug;
      name = this._preset.name;
    }

    const data: OAuthProviderFormData = {
      ...this.fields,
      name,
      slug,
      discoveryUrl: this.fields.discoveryUrl || this._preset.discoveryUrl || '',
      scopes: this._preset.scopes,
    };

    this.validation = {};
    try {
      await this.save({ data, id: this._editingProvider?.id });
      return true;
    } catch {
      return false;
    }
  }
}
