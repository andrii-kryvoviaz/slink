<?php

declare(strict_types=1);

namespace Slink\Share\Application\Service;

use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class ShareableOwnerResolver {
  public function __construct(
    private ResourceRepositoryInterface $resourceRepository,
  ) {}

  public function resolveOwnerId(ID $resourceId): ?string {
    return $this->resourceRepository->findById($resourceId->toString())?->getUser()?->getUuid();
  }
}
