<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\ValueObject\AbstractStringValueObject;

final readonly class Key extends AbstractStringValueObject {
  private const string PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*(\.[A-Za-z0-9]+)?$/D';

  protected function __construct(string $value) {
    parent::__construct($value);
  }

  protected static function validate(string $value): void {
    parent::validate($value);

    if (strlen($value) > 255) {
      throw new InvalidValueObjectException(static::label(), 'must not exceed 255 characters');
    }

    if (!preg_match(self::PATTERN, $value)) {
      throw new InvalidValueObjectException(static::label(), 'must be a plain file name');
    }
  }

  public static function of(string $stem, string $extension): self {
    return new self(sprintf('%s.%s', $stem, $extension));
  }

  public static function parse(string $value): self {
    return new self($value);
  }

  public function stem(): string {
    return pathinfo($this->value, PATHINFO_FILENAME);
  }

  public function extension(): string {
    return pathinfo($this->value, PATHINFO_EXTENSION);
  }

  public function variant(string $tag, ?string $extension = null): self {
    return self::of(sprintf('%s-%s', $this->stem(), $tag), $extension ?? $this->extension());
  }

  public function prefix(): string {
    return $this->stem() . '-';
  }
}
