<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Domain\ValueObject\AbstractValueObject;

final readonly class Name extends AbstractValueObject {
  private const int MAX_LENGTH = 100;

  private function __construct(
    private string $value,
  ) {
  }

  public static function fromString(string $name): self {
    $trimmed = trim($name);

    if ($trimmed === '') {
      throw new InvalidArgumentException('Group name cannot be empty', 'name');
    }

    if (mb_strlen($trimmed) > self::MAX_LENGTH) {
      throw new InvalidArgumentException(sprintf('Group name cannot exceed %d characters', self::MAX_LENGTH), 'name');
    }

    return new self($trimmed);
  }

  public function toString(): string {
    return $this->value;
  }
}
