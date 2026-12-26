<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use Slink\Feed\Domain\Enum\Side;
use Slink\Shared\Domain\ValueObject\Date\DateTime;

final readonly class Position {
  private function __construct(
    public float $value,
  ) {
  }

  public static function of(float $value): self {
    return new self($value);
  }

  public static function at(DateTime $time, float $offset = 0.0): self {
    return new self((float) $time->format('U.u') + $offset);
  }

  public function between(self $other): ?self {
    $lower = min($this->value, $other->value);
    $upper = max($this->value, $other->value);
    $middle = ($lower + $upper) / 2;

    if ($middle > $lower && $middle < $upper) {
      return new self($middle);
    }

    return null;
  }

  public function beside(Side $side, float $distance): self {
    if ($side === Side::Before) {
      return new self($this->value + $distance);
    }

    return new self($this->value - $distance);
  }
}
