<?php

declare(strict_types=1);

namespace Slink\Bookmark\Domain\Specification;

use Slink\Shared\Domain\ValueObject\ID;

interface PublicBookmarkSpecificationInterface {
  public function ensureResourceIsPublic(ID $resourceId): void;
}
