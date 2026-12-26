<?php

declare(strict_types=1);

namespace Slink\Bookmark\Domain\Specification;

use Slink\Bookmark\Domain\Exception\PrivateImageBookmarkException;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class PublicImageBookmarkSpecification implements PublicImageBookmarkSpecificationInterface {
  public function __construct(
    private VisibilityInterface $visibility,
  ) {
  }

  public function ensureResourceIsPublic(ID $resourceId): void {
    if (!$this->visibility->isPublic($resourceId)) {
      throw new PrivateImageBookmarkException();
    }
  }
}
