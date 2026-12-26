<?php

declare(strict_types=1);

namespace Slink\Share\Domain\ValueObject;

use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\ValueObject\AbstractStringValueObject;

final readonly class TargetPath extends AbstractStringValueObject {
  public static function fromString(string $value): self {
    return new self($value);
  }

  public function isPlain(): bool {
    return !str_contains($this->toString(), '?');
  }

  public function extension(): string {
    return pathinfo(explode('?', $this->toString(), 2)[0], PATHINFO_EXTENSION);
  }

  public function signature(): ?string {
    parse_str(explode('?', $this->toString(), 2)[1] ?? '', $query);
    $signature = $query['s'] ?? null;

    if (!is_string($signature) || $signature === '') {
      return null;
    }

    return $signature;
  }

  protected static function validate(string $value): void {
    parent::validate($value);

    if ($value[0] !== '/') {
      throw new InvalidValueObjectException(static::label(), 'must start with "/"');
    }
  }
}
