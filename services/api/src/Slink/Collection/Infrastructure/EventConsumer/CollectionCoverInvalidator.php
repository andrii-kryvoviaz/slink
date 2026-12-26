<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\EventConsumer;

use Slink\Collection\Domain\Event\CollectionWasDeleted;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Shared\Infrastructure\MessageBus\Event\AbstractEventConsumer;

final class CollectionCoverInvalidator extends AbstractEventConsumer {
  public function __construct(
    private readonly CollectionCoverGeneratorInterface $coverGenerator,
  ) {
  }

  public function handleCollectionWasDeleted(CollectionWasDeleted $event): void {
    $this->coverGenerator->invalidateCover($event->id->toString());
  }
}
