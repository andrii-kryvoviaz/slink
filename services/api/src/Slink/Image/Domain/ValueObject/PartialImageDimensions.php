<?php

declare(strict_types=1);

namespace Slink\Image\Domain\ValueObject;

use InvalidArgumentException;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;

final readonly class PartialImageDimensions extends AbstractValueObject {
  public function __construct(
    private ?int $width = null,
    private ?int $height = null
  ) {
    if ($width !== null && $width <= 0) {
      throw new InvalidArgumentException('Width must be a positive integer when provided');
    }
    if ($height !== null && $height <= 0) {
      throw new InvalidArgumentException('Height must be a positive integer when provided');
    }
    if ($width === null && $height === null) {
      throw new InvalidArgumentException('At least one dimension (width or height) must be specified');
    }
  }

  public function getHeight(): ?int {
    return $this->height;
  }

  public function getWidth(): ?int {
    return $this->width;
  }

  /**
   * @phpstan-assert-if-true !null $this->width
   * @phpstan-assert-if-true !null $this->height
   */
  public function hasBothDimensions(): bool {
    return $this->width !== null && $this->height !== null;
  }

  public function resolveToSquareCrop(): Dimensions {
    if ($this->hasBothDimensions()) {
      return new Dimensions($this->width, $this->height);
    }

    $size = (int)($this->width ?? $this->height);

    return new Dimensions($size, $size);
  }
}
