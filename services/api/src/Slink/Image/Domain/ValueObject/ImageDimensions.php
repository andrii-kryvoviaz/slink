<?php

declare(strict_types=1);

namespace Slink\Image\Domain\ValueObject;

use InvalidArgumentException;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;

final readonly class ImageDimensions extends AbstractValueObject {
  public function __construct(
    private int $width,
    private int $height
  ) {
    if ($width <= 0 || $height <= 0) {
      throw new InvalidArgumentException('Width and height must be positive integers');
    }
  }

  public function getHeight(): int {
    return $this->height;
  }

  public function getWidth(): int {
    return $this->width;
  }
}
