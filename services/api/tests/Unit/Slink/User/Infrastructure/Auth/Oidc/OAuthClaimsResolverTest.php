<?php

declare(strict_types=1);

namespace Unit\Slink\User\Infrastructure\Auth\Oidc;

use Jose\Component\Checker\ClaimCheckerManager;
use Jose\Component\Checker\ExpirationTimeChecker;
use Jose\Component\Core\JWKSet;
use Jose\Component\Signature\JWS;
use Jose\Component\Signature\JWSVerifier;
use Jose\Component\Signature\Signature;
use League\OAuth2\Client\Provider\GenericProvider;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Slink\User\Domain\Exception\IdTokenClaimValidationException;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Exception\InvalidJwsSignatureException;
use Slink\User\Domain\Exception\MissingIdTokenException;
use Slink\User\Domain\ValueObject\OAuth\ClientId;
use Slink\User\Domain\ValueObject\OAuth\DiscoveryDocument;
use Slink\User\Domain\ValueObject\OAuth\DiscoveryUrl;
use Slink\User\Domain\ValueObject\OAuth\Nonce;
use Slink\User\Domain\ValueObject\OAuth\TokenClaims;
use Slink\User\Infrastructure\Auth\Oidc\JwksProvider;
use Slink\User\Infrastructure\Auth\Oidc\JwsParser;
use Slink\User\Infrastructure\Auth\Oidc\OAuthClaimsResolver;
use Slink\User\Infrastructure\Auth\Oidc\OidcDiscoveryInterface;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Infrastructure\ReadModel\View\OAuthProviderView;
use Symfony\Component\Clock\MockClock;

final class OAuthClaimsResolverTest extends TestCase {

  #[Test]
  public function itThrowsWhenIdTokenIsMissing(): void {
    $accessToken = $this->createStub(AccessToken::class);
    $accessToken->method('getValues')->willReturn([]);

    $jwsParser = $this->createStub(JwsParser::class);
    $jwksProvider = $this->createStub(JwksProvider::class);
    $jwsVerifier = $this->createStub(JWSVerifier::class);
    $claimCheckerManager = $this->createStub(ClaimCheckerManager::class);
    $oidcDiscovery = $this->createStub(OidcDiscoveryInterface::class);

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('warning');

    $provider = $this->createStub(OAuthProviderView::class);
    $provider->method('getSlug')->willReturn(ProviderSlug::fromString('google'));

    $client = $this->createStub(GenericProvider::class);

    $resolver = new OAuthClaimsResolver(
      $jwsParser,
      $jwksProvider,
      $jwsVerifier,
      $claimCheckerManager,
      $oidcDiscovery,
      $logger,
    );

    $this->expectException(MissingIdTokenException::class);

    $resolver->resolve($client, $accessToken, $provider, Nonce::generate());
  }

  #[Test]
  public function itResolvesTheIdentityWhenTheNonceMatches(): void {
    $nonce = Nonce::generate();

    $identity = $this->resolver(['nonce' => $nonce->toString()])->resolve(...$this->arguments($nonce));

    $this->assertSame('user@local.test', (string) $identity->getEmail());
  }

  #[Test]
  public function itRejectsANonceOfAnotherLogin(): void {
    $this->expectException(InvalidCredentialsException::class);

    $this->resolver(['nonce' => Nonce::generate()->toString()])->resolve(...$this->arguments(Nonce::generate()));
  }

  #[Test]
  public function itRejectsAnIdTokenWithoutNonce(): void {
    $this->expectException(InvalidCredentialsException::class);

    $this->resolver([])->resolve(...$this->arguments(Nonce::generate()));
  }

  #[Test]
  public function itRejectsAnIdTokenWithAnInvalidSignature(): void {
    $nonce = Nonce::generate();

    $this->expectException(InvalidJwsSignatureException::class);

    $this->resolver(['nonce' => $nonce->toString()], signed: false)->resolve(...$this->arguments($nonce));
  }

  /**
   * @param array<string, mixed> $claims
   */
  #[Test]
  #[TestWith([['iss' => 'https://another-sso.test']], 'another issuer')]
  #[TestWith([['aud' => 'another-client']], 'another audience')]
  #[TestWith([['exp' => 1]], 'expired')]
  public function itRejectsAnIdTokenIssuedForAnotherContext(array $claims): void {
    $nonce = Nonce::generate();

    $this->expectException(IdTokenClaimValidationException::class);

    $this->resolver(['nonce' => $nonce->toString(), ...$claims])->resolve(...$this->arguments($nonce));
  }

  /**
   * @param array<string, mixed> $claims
   */
  private function resolver(array $claims, bool $signed = true): OAuthClaimsResolver {
    $signature = $this->createStub(Signature::class);
    $signature->method('getProtectedHeader')->willReturn(['alg' => 'RS256', 'kid' => 'key-1']);

    $jws = $this->createStub(JWS::class);
    $jws->method('getSignature')->willReturn($signature);

    $jwsParser = $this->createStub(JwsParser::class);
    $jwsParser->method('parse')->willReturn($jws);
    $jwsParser->method('extractClaims')->willReturn(TokenClaims::fromPayload([
      'iss' => 'https://sso.test',
      'aud' => 'client-id-123',
      'sub' => 'subject-1',
      'email' => 'user@local.test',
      ...$claims,
    ]));

    $jwksProvider = $this->createStub(JwksProvider::class);
    $jwksProvider->method('getKeySet')->willReturn(new JWKSet([]));

    $jwsVerifier = $this->createStub(JWSVerifier::class);
    $jwsVerifier->method('verifyWithKeySet')->willReturn($signed);

    $oidcDiscovery = $this->createStub(OidcDiscoveryInterface::class);
    $oidcDiscovery->method('discover')->willReturn(DiscoveryDocument::fromPayload([
      'authorizationEndpoint' => 'https://sso.test/auth',
      'tokenEndpoint' => 'https://sso.test/token',
      'userinfoEndpoint' => 'https://sso.test/userinfo',
      'jwksUri' => 'https://sso.test/jwks',
      'issuer' => 'https://sso.test',
    ]));

    return new OAuthClaimsResolver(
      $jwsParser,
      $jwksProvider,
      $jwsVerifier,
      new ClaimCheckerManager([new ExpirationTimeChecker(new MockClock())]),
      $oidcDiscovery,
      $this->createStub(LoggerInterface::class),
    );
  }

  /**
   * @return array{GenericProvider, AccessToken, OAuthProviderView, Nonce}
   */
  private function arguments(Nonce $nonce): array {
    $accessToken = $this->createStub(AccessToken::class);
    $accessToken->method('getValues')->willReturn(['id_token' => 'header.payload.signature']);

    $provider = $this->createStub(OAuthProviderView::class);
    $provider->method('getSlug')->willReturn(ProviderSlug::fromString('google'));
    $provider->method('getClientId')->willReturn(ClientId::fromString('client-id-123'));
    $provider->method('getDiscoveryUrl')->willReturn(DiscoveryUrl::fromString('https://sso.test/.well-known/openid-configuration'));

    return [$this->createStub(GenericProvider::class), $accessToken, $provider, $nonce];
  }
}
