import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';

export function report(cause: unknown) {
  if (cause instanceof Error) {
    printErrorsAsToastMessage(cause);
  } else {
    printErrorsAsToastMessage(undefined);
  }
}
