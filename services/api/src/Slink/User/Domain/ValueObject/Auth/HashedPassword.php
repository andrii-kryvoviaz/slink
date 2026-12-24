<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\Auth;

use Slink\Shared\Domain\ValueObject\AbstractValueObject;
use Slink\User\Domain\Service\BcryptHasher;

final readonly class HashedPassword extends AbstractValueObject {
  /**
   * @param string $hashedPassword
   */
  private function __construct(private string $hashedPassword) {
  }
  
  /**
   * @param string $plainPassword
   * @return self
   */
  public static function encode(#[\SensitiveParameter] string $plainPassword): self {
    return new self(BcryptHasher::hash($plainPassword));
  }
  
  /**
   * @return self
   */
  public static function none(): self {
    return new self('');
  }
  
  /**
   * @param string $hashedPassword
   * @return self
   */
  public static function fromHash(string $hashedPassword): self {
    return new self($hashedPassword);
  }
  
  /**
   * @param string $plainPassword
   * @return bool
   */
  public function match(#[\SensitiveParameter] string $plainPassword): bool {
    if (!$this->exists()) {
      return false;
    }

    return \password_verify($plainPassword, $this->hashedPassword);
  }
  
  #[\Override]
  public function equals(?AbstractValueObject $other): bool {
    return $other instanceof self && \hash_equals($this->hashedPassword, $other->hashedPassword);
  }
  
  /**
   * @return bool
   */
  public function exists(): bool {
    return $this->hashedPassword !== '';
  }
  
  /**
   * @return string
   */
  #[\Override]
  public function toString(): string {
    return $this->hashedPassword;
  }
}