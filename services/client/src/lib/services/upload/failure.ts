import {
  GoneException,
  PayloadTooLargeException,
  UnauthorizedException,
  ValidationException,
} from '@slink/api/Exceptions';

import { extractShortErrorMessage } from '@slink/lib/utils/error/extractErrorMessage';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

type Message = keyof typeof messages.upload;

interface Kind {
  type: new (...args: never[]) => Error;
  message: Message;
  expired: boolean;
}

const kinds: readonly Kind[] = [
  { type: PayloadTooLargeException, message: 'tooLarge', expired: false },
  { type: UnauthorizedException, message: 'sessionExpired', expired: true },
  { type: GoneException, message: 'sessionExpired', expired: true },
  { type: TypeError, message: 'connectionInterrupted', expired: false },
];

const names: Partial<Record<string, Message>> = {
  TimeoutError: 'timedOut',
  AbortError: 'connectionInterrupted',
};

const find = (error: unknown) =>
  kinds.find(({ type }) => error instanceof type);

export const expired = (error: unknown): boolean =>
  find(error)?.expired ?? false;

export function text(error: unknown): string {
  if (!(error instanceof Error)) return String(error);

  const message = names[error.name] ?? find(error)?.message;
  if (message) return messages.upload[message];

  if (error instanceof ValidationException && error.violations.length > 1) {
    return error.violations.map((violation) => violation.message).join('; ');
  }

  return extractShortErrorMessage(error);
}

export function readable(error: unknown): Error {
  if (error instanceof ValidationException) return error;

  return new Error(text(error));
}
