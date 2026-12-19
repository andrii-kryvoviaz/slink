<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\EventStore\Repository;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use EventSauce\EventSourcing\Message;
use EventSauce\EventSourcing\UnableToPersistMessages;
use EventSauce\MessageRepository\DoctrineMessageRepository\DoctrineMessageRepository;
use Slink\Shared\Domain\Exception\ConflictException;

final class MessageRepository extends DoctrineMessageRepository {
  #[\Override]
  public function persist(Message ...$messages): void {
    try {
      parent::persist(...$messages);
    } catch (UnableToPersistMessages $exception) {
      if ($exception->getPrevious() instanceof UniqueConstraintViolationException) {
        throw new ConflictException(previous: $exception);
      }

      throw $exception;
    }
  }
}
