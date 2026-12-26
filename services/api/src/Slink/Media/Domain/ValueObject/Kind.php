<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Resource\Domain\Enum\ResourceType;

interface Kind {
  public function type(): ResourceType;

  /**
   * @return array{width?: int, height?: int}
   */
  public function facts(): array;
}
