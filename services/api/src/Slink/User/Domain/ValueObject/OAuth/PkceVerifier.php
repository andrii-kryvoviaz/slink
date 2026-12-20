<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\OAuth;

use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\ValueObject\AbstractRandomValueObject;

final readonly class PkceVerifier extends AbstractRandomValueObject {
  protected static function validate(#[\SensitiveParameter] string $value): void {
    if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $value)) {
      throw new InvalidValueObjectException(static::label(), 'must be 43 to 128 unreserved characters');
    }
  }
}
