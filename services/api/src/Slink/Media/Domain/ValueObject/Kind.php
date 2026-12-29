<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Resource\Domain\Enum\ResourceType;

interface Kind {
  public function type(): ResourceType;

  public function preview(string $file): string;

  /**
   * @return array{width?: int, height?: int, duration?: float}
   */
  public function facts(): array;
}
