<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Repository;

use Slink\Shared\Domain\ValueObject\ID;

interface ResourceRepositoryInterface {
  public function countView(ID $resourceId, ?ID $viewerId = null): void;
}
