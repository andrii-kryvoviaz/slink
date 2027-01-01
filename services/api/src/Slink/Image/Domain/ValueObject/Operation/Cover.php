<?php

declare(strict_types=1);

namespace Slink\Image\Domain\ValueObject\Operation;

use Slink\Media\Domain\ValueObject\Dimensions;

final readonly class Cover implements ImageOperation {
  public function __construct(
    public Dimensions $dimensions,
    public bool $upscale
  ) {
  }
}
