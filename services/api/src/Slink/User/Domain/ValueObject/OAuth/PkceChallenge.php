<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\OAuth;

use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\ValueObject\AbstractStringValueObject;

final readonly class PkceChallenge extends AbstractStringValueObject {
  protected static function validate(string $value): void {
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $value)) {
      throw new InvalidValueObjectException(static::label(), 'must be an unpadded base64url SHA-256 digest');
    }
  }

  public static function fromString(string $value): self {
    return new self($value);
  }

  public static function fromVerifier(PkceVerifier $verifier): self {
    return new self(self::digest($verifier->toString()));
  }

  public function matches(PkceVerifier $verifier): bool {
    return hash_equals($this->value, self::digest($verifier->toString()));
  }

  private static function digest(#[\SensitiveParameter] string $value): string {
    return rtrim(strtr(base64_encode(hash('sha256', $value, true)), '+/', '-_'), '=');
  }
}
