<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\MessageBus\Command;

use Slink\Shared\Application\Command\Conflict;
use Slink\Shared\Domain\Exception\ConflictException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

final readonly class Retry implements MiddlewareInterface {
  public function handle(Envelope $envelope, StackInterface $stack): Envelope {
    return Conflict::retry(static function () use ($envelope, $stack): Envelope {
      $attempt = clone $stack;

      try {
        return $attempt->next()->handle($envelope, $attempt);
      } catch (HandlerFailedException $exception) {
        $conflicts = $exception->getWrappedExceptions(ConflictException::class, true);

        throw \array_values($conflicts)[0] ?? $exception;
      }
    });
  }
}
