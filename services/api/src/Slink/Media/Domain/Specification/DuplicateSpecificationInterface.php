<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Specification;

use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\ID;

interface DuplicateSpecificationInterface {
  public function ensureNoDuplicate(MediaMetadata $metadata, ?ID $userId = null): void;
}
