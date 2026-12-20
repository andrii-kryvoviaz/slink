<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\OAuth;

use Slink\Shared\Domain\ValueObject\AbstractValueObject;

final readonly class AuthorizationResponse extends AbstractValueObject {
  private function __construct(
    private AuthorizationCode $code,
    private OAuthState $state,
    private ?Issuer $issuer,
  ) {}

  public static function create(AuthorizationCode $code, OAuthState $state, ?Issuer $issuer): self {
    return new self($code, $state, $issuer);
  }

  public function getCode(): AuthorizationCode {
    return $this->code;
  }

  public function getState(): OAuthState {
    return $this->state;
  }

  public function getIssuer(): ?Issuer {
    return $this->issuer;
  }
}
