<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use InvalidArgumentException;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;

final readonly class Dimensions extends AbstractValueObject {
  private const array QUARTER_TURNS = [90, -90, 270, -270];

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

  public function turned(int $rotation): self {
    if (!in_array($rotation, self::QUARTER_TURNS, true)) {
      return $this;
    }

    return new self($this->height, $this->width);
  }
}
