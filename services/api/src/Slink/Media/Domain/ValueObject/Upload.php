<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Media\Domain\Format\Format;

final readonly class Upload {
  public function __construct(
    public Format $format,
    public string $mimeType,
    public int $size,
  ) {
  }
}
