<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\OAuth;

use Slink\Shared\Domain\ValueObject\AbstractValueObject;
use Slink\User\Domain\Exception\OAuthStateExpiredException;

final readonly class OAuthContext extends AbstractValueObject {
  private function __construct(
    private AuthorizationRequest $request,
    private PkceChallenge $challenge,
  ) {}

  public static function create(AuthorizationRequest $request, PkceChallenge $challenge): self {
    return new self($request, $challenge);
  }

  /**
   * @param array{request?: array{state: string, provider: string, redirectUri: string, verifier: string, nonce: string}, challenge?: string} $payload
   */
  public static function fromPayload(array $payload): self {
    if (!isset($payload['request'], $payload['challenge'])) {
      throw new OAuthStateExpiredException();
    }

    return new self(
      AuthorizationRequest::fromPayload($payload['request']),
      PkceChallenge::fromString($payload['challenge']),
    );
  }

  /**
   * @return array{request: array{state: string, provider: string, redirectUri: string, verifier: string, nonce: string}, challenge: string}
   */
  public function toPayload(): array {
    return [
      'request' => $this->request->toPayload(),
      'challenge' => $this->challenge->toString(),
    ];
  }

  public function isBoundTo(PkceVerifier $verifier): bool {
    return $this->challenge->matches($verifier);
  }

  public function getState(): OAuthState {
    return $this->request->getState();
  }

  public function getRequest(): AuthorizationRequest {
    return $this->request;
  }
}
