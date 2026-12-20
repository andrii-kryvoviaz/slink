<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\OAuth;

use Slink\Shared\Domain\ValueObject\AbstractValueObject;

final readonly class AuthorizationRequest extends AbstractValueObject {
  private function __construct(
    private OAuthState $state,
    private ProviderSlug $provider,
    private RedirectUri $redirectUri,
    private PkceVerifier $verifier,
    private Nonce $nonce,
  ) {}

  public static function start(ProviderSlug $provider, RedirectUri $redirectUri): self {
    return new self(
      OAuthState::generate(),
      $provider,
      $redirectUri,
      PkceVerifier::generate(),
      Nonce::generate(),
    );
  }

  /**
   * @param array{state: string, provider: string, redirectUri: string, verifier: string, nonce: string} $payload
   */
  public static function fromPayload(array $payload): self {
    return new self(
      OAuthState::fromString($payload['state']),
      ProviderSlug::fromString($payload['provider']),
      RedirectUri::fromString($payload['redirectUri']),
      PkceVerifier::fromString($payload['verifier']),
      Nonce::fromString($payload['nonce']),
    );
  }

  /**
   * @return array{state: string, provider: string, redirectUri: string, verifier: string, nonce: string}
   */
  public function toPayload(): array {
    return [
      'state' => $this->state->toString(),
      'provider' => $this->provider->toString(),
      'redirectUri' => $this->redirectUri->toString(),
      'verifier' => $this->verifier->toString(),
      'nonce' => $this->nonce->toString(),
    ];
  }

  /**
   * @return array{state: string, nonce: string, code_challenge: string}
   */
  public function toParameters(): array {
    return [
      'state' => $this->state->toString(),
      'nonce' => $this->nonce->toString(),
      'code_challenge' => PkceChallenge::fromVerifier($this->verifier)->toString(),
    ];
  }

  public function getState(): OAuthState {
    return $this->state;
  }

  public function getProvider(): ProviderSlug {
    return $this->provider;
  }

  public function getRedirectUri(): RedirectUri {
    return $this->redirectUri;
  }

  public function getVerifier(): PkceVerifier {
    return $this->verifier;
  }

  public function getNonce(): Nonce {
    return $this->nonce;
  }
}
