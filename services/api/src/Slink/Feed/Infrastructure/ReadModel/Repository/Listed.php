<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\ReadModel\Repository;

use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Item;

trait Listed {
  private function listed(string $resource): string {
    return \sprintf(
      "EXISTS (SELECT listed.uuid FROM %s listed JOIN listed.root explore WHERE IDENTITY(listed.resource) = %s.uuid AND explore.type = '%s')",
      Item::class,
      $resource,
      FeedType::Explore->value,
    );
  }
}
