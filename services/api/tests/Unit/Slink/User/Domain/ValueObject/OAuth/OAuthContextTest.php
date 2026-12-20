<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\OAuth;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\Exception\OAuthStateExpiredException;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationRequest;
use Slink\User\Domain\ValueObject\OAuth\OAuthContext;
use Slink\User\Domain\ValueObject\OAuth\PkceChallenge;
use Slink\User\Domain\ValueObject\OAuth\PkceVerifier;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Domain\ValueObject\OAuth\RedirectUri;

final class OAuthContextTest extends TestCase {
  private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
  private const string CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

  #[Test]
  public function itRoundtripsViaPayload(): void {
    $original = OAuthContext::create(
      AuthorizationRequest::start(ProviderSlug::fromString('keycloak'), RedirectUri::fromString('https://app.test/auth/callback')),
      PkceChallenge::fromString(self::CHALLENGE),
    );

    $restored = OAuthContext::fromPayload($original->toPayload());

    $this->assertSame($original->toPayload(), $restored->toPayload());
    $this->assertTrue($restored->isBoundTo(PkceVerifier::fromString(self::VERIFIER)));
  }

  #[Test]
  public function itRejectsPayloadStoredBeforeLoginBinding(): void {
    $this->expectException(OAuthStateExpiredException::class);

    OAuthContext::fromPayload([
      'provider' => 'keycloak',
      'redirectUri' => 'https://app.test/auth/callback',
      'pkceVerifier' => 'legacy-verifier',
    ]);
  }

  #[Test]
  public function itIsNotBoundToAnotherVerifier(): void {
    $context = OAuthContext::create(
      AuthorizationRequest::start(ProviderSlug::fromString('keycloak'), RedirectUri::fromString('https://app.test/auth/callback')),
      PkceChallenge::fromString(self::CHALLENGE),
    );

    $this->assertFalse($context->isBoundTo(PkceVerifier::generate()));
  }
}
