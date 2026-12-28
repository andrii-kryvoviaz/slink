<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Slink\Shared\Domain\Attribute\Marks;

final readonly class AllowedFormats {
  private const string ALL = 'all';

  private function __construct(
    private string $value,
  ) {
  }

  public static function of(string $value): self {
    if ($value === '-1') {
      return new self(self::ALL);
    }

    return new self($value);
  }

  public function allows(Format $format): bool {
    if ($this->value === self::ALL) {
      return true;
    }

    if (is_numeric($this->value)) {
      return $this->references($format);
    }

    return in_array($format->value, explode(',', $this->value), true);
  }

  public function toString(): string {
    return $this->value;
  }

  private function references(Format $format): bool {
    $marks = Marks::of($format);

    return $marks->has(Reference::class) && $marks->get(Reference::class)->isIn((int) $this->value);
  }
}
