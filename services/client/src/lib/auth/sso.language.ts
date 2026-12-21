import { localize } from '@slink/lib/utils/i18n';

export const reasons = {
  access_denied: () =>
    localize('Sign-in was cancelled or refused by the provider.'),
  login_required: () => localize('Sign in with the provider, then try again.'),
  consent_required: () =>
    localize("Access wasn't granted. Please try again and allow access."),
} as const satisfies Record<string, () => string>;

export const restart = () =>
  localize('Sign-in could not be completed. Please start again.');
