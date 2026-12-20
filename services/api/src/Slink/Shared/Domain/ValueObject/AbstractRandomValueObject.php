<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\ValueObject;

abstract readonly class AbstractRandomValueObject extends AbstractStringValueObject {
  private const int BYTES = 32;

  final protected function __construct(#[\SensitiveParameter] string $value) {
    parent::__construct($value);
  }

  public static function generate(): static {
    return new static(bin2hex(random_bytes(self::BYTES)));
  }

  public static function fromString(#[\SensitiveParameter] string $value): static {
    return new static($value);
  }

  public function matches(#[\SensitiveParameter] ?string $value): bool {
    return $value !== null && hash_equals($this->value, $value);
  }
}
