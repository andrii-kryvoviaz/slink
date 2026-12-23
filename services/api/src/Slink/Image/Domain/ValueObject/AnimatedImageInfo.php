<?php

declare(strict_types=1);

namespace Slink\Image\Domain\ValueObject;

use InvalidArgumentException;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;

final readonly class AnimatedImageInfo extends AbstractValueObject {
  public function __construct(
    private bool $isAnimated,
    private int  $frameCount = 1
  ) {
    if ($frameCount < 1) {
      throw new InvalidArgumentException('Frame count must be at least 1');
    }
  }

  public static function animated(int $frameCount): self {
    return new self(true, $frameCount);
  }

  public static function static(): self {
    return new self(false, 1);
  }

  public function getFrameCount(): int {
    return $this->frameCount;
  }

  public function isAnimated(): bool {
    return $this->isAnimated;
  }
}
