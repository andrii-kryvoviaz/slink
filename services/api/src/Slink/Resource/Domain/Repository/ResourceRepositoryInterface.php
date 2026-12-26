<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Repository;

use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\ID;

interface ResourceRepositoryInterface {
  public function findById(string $id): ?ResourceView;

  /**
   * @param list<string> $ids
   */
  public function preload(array $ids): void;

  public function countView(ID $resourceId, ?ID $viewerId = null): void;
}
