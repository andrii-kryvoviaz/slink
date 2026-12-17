import type { ErrorList } from '@slink/api/Exceptions';

import { context, use } from '@slink/lib/state';
import { action } from '@slink/lib/utils/form/action.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

type Feedback = { errors?: ErrorList; displayName?: string; section?: string };
type Updated = Feedback & { profileWasUpdated?: boolean };
type Changed = Feedback & { passwordWasChanged?: boolean };

export const Input = context<{ readonly form: Feedback | null | undefined }>();

export class Profile {
  private readonly input = use(Input);
  readonly update = action<Updated, Feedback>({
    initial: () => {
      const form = this.input.form;
      if (form?.section === 'profile') return form;
    },
    success: (data) => {
      if (data.profileWasUpdated) toast.success(messages.profile.updated);
    },
  });
  readonly changePassword = action<Changed, Feedback>({
    initial: () => {
      const form = this.input.form;
      if (form?.section === 'password') return form;
    },
    success: (data) => {
      if (data.passwordWasChanged)
        toast.success(messages.profile.passwordChanged);
    },
  });
}
