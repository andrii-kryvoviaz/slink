<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\ValueObject;

use Slink\Shared\Domain\Exception\InvalidValueObjectException;

final readonly class Size {
  private const string PATTERN = '/^(\d+)(?:([kmg])i?)?$/i';
  private const array UNITS = [
    '' => 1,
    'k' => 1024,
    'm' => 1024 ** 2,
    'g' => 1024 ** 3,
  ];

  private function __construct(
    public int $bytes,
  ) {
  }

  /**
   * @throws InvalidValueObjectException
   */
  public static function parse(string $value): self {
    if (!preg_match(self::PATTERN, $value, $matches)) {
      throw new InvalidValueObjectException('size', sprintf('"%s" is not a number with an optional unit k, M or G', $value));
    }

    return new self((int) $matches[1] * self::UNITS[strtolower($matches[2] ?? '')]);
  }

  public function isExceededBy(int $bytes): bool {
    return $bytes > $this->bytes;
  }

  public function toString(): string {
    if ($this->bytes % self::UNITS['m'] === 0) {
      return intdiv($this->bytes, self::UNITS['m']) . 'M';
    }

    return (int) ceil($this->bytes / self::UNITS['k']) . 'k';
  }
}
