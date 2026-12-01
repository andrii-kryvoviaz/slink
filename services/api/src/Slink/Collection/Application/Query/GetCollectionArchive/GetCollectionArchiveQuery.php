<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollectionArchive;

use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class GetCollectionArchiveQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    private string $collectionId,
  ) {
  }

  public function getCollectionId(): string {
    return $this->collectionId;
  }

  public function getId(): string {
    return $this->collectionId;
  }
}
