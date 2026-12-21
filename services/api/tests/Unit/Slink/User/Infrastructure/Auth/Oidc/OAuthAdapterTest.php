<?php

declare(strict_types=1);

namespace Unit\Slink\User\Infrastructure\Auth\Oidc;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use League\OAuth2\Client\Provider\GenericProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Repository\OAuthProviderRepositoryInterface;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationCode;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationRequest;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationResponse;
use Slink\User\Domain\ValueObject\OAuth\DiscoveryDocument;
use Slink\User\Domain\ValueObject\OAuth\DiscoveryUrl;
use Slink\User\Domain\ValueObject\OAuth\Issuer;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\OAuthScopes;
use Slink\User\Domain\ValueObject\OAuth\PkceChallenge;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Domain\ValueObject\OAuth\RedirectUri;
use Slink\User\Infrastructure\Auth\Oidc\OAuthAdapter;
use Slink\User\Infrastructure\Auth\Oidc\OAuthClaimsResolver;
use Slink\User\Infrastructure\Auth\Oidc\OAuthClientFactoryInterface;
use Slink\User\Infrastructure\Auth\Oidc\OidcDiscoveryInterface;
use Slink\User\Infrastructure\ReadModel\View\OAuthProviderView;

final class OAuthAdapterTest extends TestCase {
  private const string ISSUER = 'https://sso.test/realms/main';

  private ?RequestInterface $sent = null;

  #[Test]
  public function itAuthorizesWithTheParametersOfTheLogin(): void {
    $request = $this->request();

    $url = $this->adapter()->getAuthorizationUrl($this->provider(), $request);

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $this->assertSame($request->getState()->toString(), $query['state'] ?? null);
    $this->assertSame($request->getNonce()->toString(), $query['nonce'] ?? null);
    $this->assertSame(PkceChallenge::fromVerifier($request->getVerifier())->toString(), $query['code_challenge'] ?? null);
    $this->assertSame('S256', $query['code_challenge_method'] ?? null);
  }

  #[Test]
  public function itSendsTheVerifierOfTheLoginWithTheTokenRequest(): void {
    $request = $this->request();

    $this->adapter()->exchangeCode($request, $this->response($request, Issuer::fromString(self::ISSUER)));

    $this->assertNotNull($this->sent);
    parse_str((string) $this->sent->getBody(), $body);
    $this->assertSame($request->getVerifier()->toString(), $body['code_verifier'] ?? null);
    $this->assertSame('auth-code-123', $body['code'] ?? null);
  }

  #[Test]
  public function itRejectsAnUnexpectedIssuer(): void {
    $request = $this->request();

    $this->assertRejectedWithoutRedeeming($request, $this->response($request, Issuer::fromString('https://evil.test')));
  }

  #[Test]
  public function itRejectsAMissingIssuerWhenTheProviderAdvertisesIt(): void {
    $request = $this->request();

    $this->assertRejectedWithoutRedeeming($request, $this->response($request, null));
  }

  #[Test]
  public function itRejectsACodeTheProviderRefuses(): void {
    $request = $this->request();
    $adapter = $this->adapter(new Response(400, ['Content-Type' => 'application/json'], '{"error":"invalid_grant"}'));

    $this->expectException(InvalidCredentialsException::class);

    $adapter->exchangeCode($request, $this->response($request, Issuer::fromString(self::ISSUER)));
  }

  private function assertRejectedWithoutRedeeming(AuthorizationRequest $request, AuthorizationResponse $response): void {
    try {
      $this->adapter()->exchangeCode($request, $response);
      $this->fail('Authorization response was accepted');
    } catch (InvalidCredentialsException) {
      $this->assertNull($this->sent);
    }
  }

  private function adapter(
    Response $token = new Response(200, ['Content-Type' => 'application/json'], '{"access_token":"access","token_type":"Bearer","id_token":"id"}'),
  ): OAuthAdapter {
    $document = DiscoveryDocument::fromPayload([
      'authorizationEndpoint' => 'https://sso.test/auth',
      'tokenEndpoint' => 'https://sso.test/token',
      'userinfoEndpoint' => 'https://sso.test/userinfo',
      'jwksUri' => 'https://sso.test/jwks',
      'issuer' => self::ISSUER,
      'issuerParameter' => true,
    ]);

    $discovery = $this->createStub(OidcDiscoveryInterface::class);
    $discovery->method('discover')->willReturn($document);

    $factory = $this->createStub(OAuthClientFactoryInterface::class);
    $factory->method('create')->willReturnCallback(fn ($provider, RedirectUri $redirectUri): GenericProvider => $this->client($document, $redirectUri, $token));

    $repository = $this->createStub(OAuthProviderRepositoryInterface::class);
    $repository->method('findByProvider')->willReturn($this->provider());

    $resolver = $this->createStub(OAuthClaimsResolver::class);
    $resolver->method('resolve')->willReturn($this->createStub(OAuthIdentity::class));

    return new OAuthAdapter($factory, $resolver, $repository, $discovery, $this->createStub(LoggerInterface::class));
  }

  private function client(DiscoveryDocument $document, RedirectUri $redirectUri, Response $token): GenericProvider {
    $stack = HandlerStack::create(new MockHandler([
      function (RequestInterface $request) use ($token): Response {
        $this->sent = $request;

        return $token;
      },
    ]));

    $client = new GenericProvider([
      'clientId' => 'client-id-123',
      'clientSecret' => 'client-secret-456',
      'redirectUri' => $redirectUri->toString(),
      'urlAuthorize' => $document->getAuthorizationEndpoint(),
      'urlAccessToken' => $document->getTokenEndpoint(),
      'urlResourceOwnerDetails' => $document->getUserinfoEndpoint(),
    ]);
    $client->setHttpClient(new Client(['handler' => $stack]));

    return $client;
  }

  private function provider(): OAuthProviderView {
    $provider = $this->createStub(OAuthProviderView::class);
    $provider->method('isEnabled')->willReturn(true);
    $provider->method('getSlug')->willReturn(ProviderSlug::fromString('keycloak'));
    $provider->method('getDiscoveryUrl')->willReturn(DiscoveryUrl::fromString('https://sso.test/.well-known/openid-configuration'));
    $provider->method('getScopes')->willReturn(OAuthScopes::fromString('openid email profile'));

    return $provider;
  }

  private function request(): AuthorizationRequest {
    return AuthorizationRequest::start(ProviderSlug::fromString('keycloak'), RedirectUri::fromString('https://app.test/profile/sso/callback'));
  }

  private function response(AuthorizationRequest $request, ?Issuer $issuer): AuthorizationResponse {
    return AuthorizationResponse::create(AuthorizationCode::fromString('auth-code-123'), $request->getState(), $issuer);
  }
}
