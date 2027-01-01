<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Media\Domain\Enum\Poster;
use Slink\Resource\Domain\Enum\ResourceType;

interface Kind {
  public function type(): ResourceType;

  public function preview(string $file): string;

  /**
   * @return list<string>
   */
  public function files(string $file): array;

  /**
   * @return array{width?: int, height?: int, duration?: float, poster?: value-of<Poster>}
   */
  public function facts(): array;
}
