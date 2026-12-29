<?php

declare(strict_types=1);

namespace Slink\Bookmark\Domain\Specification;

use Slink\Bookmark\Domain\Exception\SelfBookmarkException;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class SelfBookmarkSpecification implements SelfBookmarkSpecificationInterface {
  public function __construct(
    private ResourceRepositoryInterface $resourceRepository,
  ) {
  }

  public function ensureNotSelfBookmark(ID $resourceId, ID $userId): void {
    $resource = $this->resourceRepository->findById($resourceId->toString());

    if ($resource !== null && $resource->isOwnedBy($userId)) {
      throw new SelfBookmarkException();
    }
  }
}
