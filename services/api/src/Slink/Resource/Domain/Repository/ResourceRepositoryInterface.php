<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Repository;

use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\ID;

interface ResourceRepositoryInterface {
  public function findById(string $id): ?ResourceView;

  /**
   * @param list<string> $ids
   * @return array<string, ResourceView> Map of resourceId => ResourceView, in the order of the ids
   */
  public function findByIds(array $ids): array;

  public function countView(ID $resourceId, ?ID $viewerId = null): void;
}
