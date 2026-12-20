<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\OAuth;

use Slink\Shared\Domain\ValueObject\AbstractCompoundValueObject;

final readonly class DiscoveryDocument extends AbstractCompoundValueObject {
  private function __construct(
    private string $authorizationEndpoint,
    private string $tokenEndpoint,
    private string $userinfoEndpoint,
    private string $jwksUri,
    private string $issuer,
    private bool $issuerParameter,
  ) {}

  /**
   * @param array{authorizationEndpoint: string, tokenEndpoint: string, userinfoEndpoint: string, jwksUri: string, issuer: string, issuerParameter?: bool} $payload
   */
  public static function fromPayload(array $payload): static {
    return new self(
      $payload['authorizationEndpoint'],
      $payload['tokenEndpoint'],
      $payload['userinfoEndpoint'],
      $payload['jwksUri'],
      $payload['issuer'],
      $payload['issuerParameter'] ?? false,
    );
  }

  /**
   * @return array{authorizationEndpoint: string, tokenEndpoint: string, userinfoEndpoint: string, jwksUri: string, issuer: string, issuerParameter: bool}
   */
  public function toPayload(): array {
    return [
      'authorizationEndpoint' => $this->authorizationEndpoint,
      'tokenEndpoint' => $this->tokenEndpoint,
      'userinfoEndpoint' => $this->userinfoEndpoint,
      'jwksUri' => $this->jwksUri,
      'issuer' => $this->issuer,
      'issuerParameter' => $this->issuerParameter,
    ];
  }

  public function getAuthorizationEndpoint(): string {
    return $this->authorizationEndpoint;
  }

  public function getTokenEndpoint(): string {
    return $this->tokenEndpoint;
  }

  public function getUserinfoEndpoint(): string {
    return $this->userinfoEndpoint;
  }

  public function getJwksUri(): JwksUri {
    return JwksUri::fromString($this->jwksUri);
  }

  public function getIssuer(): Issuer {
    return Issuer::fromString($this->issuer);
  }

  public function accepts(?Issuer $issuer): bool {
    if ($issuer === null) {
      return !$this->issuerParameter;
    }

    return $this->getIssuer()->equals($issuer);
  }
}
