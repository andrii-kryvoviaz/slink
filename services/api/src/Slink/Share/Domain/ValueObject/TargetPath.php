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
    preg_match('/\.([A-Za-z0-9]+)$/D', explode('?', $this->toString(), 2)[0], $match);

    return $match[1] ?? '';
  }

  public function variant(): Variant {
    $parameters = [];

    foreach ($this->query() as $name => $value) {
      if ($name !== 's' && is_string($value)) {
        $parameters[(string) $name] = self::typed($value);
      }
    }

    return new Variant($this->extension() ?: null, $parameters);
  }

  public function signature(): ?string {
    $signature = $this->query()['s'] ?? null;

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

  /**
   * @return array<int|string, mixed>
   */
  private function query(): array {
    parse_str(explode('?', $this->toString(), 2)[1] ?? '', $query);

    return $query;
  }

  private static function typed(string $value): int|string {
    if (preg_match('/^-?\d+$/D', $value) !== 1) {
      return $value;
    }

    return (int) $value;
  }
}
