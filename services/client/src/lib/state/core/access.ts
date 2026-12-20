import { isHttpError } from '@sveltejs/kit';

import { HttpException } from '@slink/api/Exceptions';
import { HttpStatus } from '@slink/api/Http/HttpStatus';

const terminal: readonly number[] = [
  HttpStatus.Forbidden,
  HttpStatus.NotFound,
  HttpStatus.Gone,
];

export function unavailable(cause: unknown) {
  return (
    (cause instanceof HttpException || isHttpError(cause)) &&
    terminal.includes(cause.status)
  );
}
