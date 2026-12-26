<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Feed;

use Ramsey\Uuid\Uuid;
use Slink\Shared\Domain\Exception\InvalidArgumentException;

final readonly class FeedItemsRequest {
  /**
   * @param array<mixed> $resourceIds
   */
  public function __construct(
    public array $resourceIds = [],
  ) {
  }

  /**
   * @return list<string>
   */
  public function ids(): array {
    $ids = [];

    foreach ($this->resourceIds as $resourceId) {
      if (!is_string($resourceId) || !Uuid::isValid($resourceId)) {
        throw new InvalidArgumentException('Each entry must be the id of a resource.', 'resourceIds');
      }

      $ids[] = $resourceId;
    }

    return $ids;
  }
}
