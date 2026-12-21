<?php

declare(strict_types=1);

namespace Slink\User\Infrastructure\Auth\Oidc;

use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\GenericProvider;
use League\OAuth2\Client\Token\AccessToken;
use Psr\Log\LoggerInterface;
use Slink\User\Domain\Contracts\OAuthAdapterInterface;
use Slink\User\Domain\Contracts\OAuthProviderProfile;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Repository\OAuthProviderRepositoryInterface;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationRequest;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationResponse;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;

final readonly class OAuthAdapter implements OAuthAdapterInterface {
  public function __construct(
    private OAuthClientFactoryInterface $clientFactory,
    private OAuthClaimsResolver $claimsResolver,
    private OAuthProviderRepositoryInterface $providerRepository,
    private OidcDiscoveryInterface $oidcDiscovery,
    private LoggerInterface $logger,
  ) {}

  #[\Override]
  public function getAuthorizationUrl(OAuthProviderProfile $provider, AuthorizationRequest $request): string {
    $oauthClient = $this->clientFactory->create($provider, $request->getRedirectUri());

    return $oauthClient->getAuthorizationUrl([
      'scope' => (string) $provider->getScopes(),
      'code_challenge_method' => GenericProvider::PKCE_METHOD_S256,
      ...$request->toParameters(),
    ]);
  }

  #[\Override]
  public function exchangeCode(AuthorizationRequest $request, AuthorizationResponse $response): OAuthIdentity {
    $provider = $this->providerRepository->findByProvider($request->getProvider());

    if (!$provider?->isEnabled()) {
      throw new InvalidCredentialsException();
    }

    if (!$this->oidcDiscovery->discover($provider->getDiscoveryUrl())->accepts($response->getIssuer())) {
      $this->logger->warning('OIDC authorization response issuer does not match the provider, denying authentication', [
        'provider' => $provider->getSlug()->toString(),
      ]);

      throw new InvalidCredentialsException();
    }

    $oauthClient = $this->clientFactory->create($provider, $request->getRedirectUri());

    try {
      $accessToken = $oauthClient->getAccessToken('authorization_code', [
        'code' => $response->getCode()->toString(),
        'code_verifier' => $request->getVerifier()->toString(),
      ]);
    } catch (IdentityProviderException $exception) {
      $this->logger->warning('SSO token exchange rejected', [
        'error' => $exception->getMessage(),
        'response' => $exception->getResponseBody(),
      ]);

      throw new InvalidCredentialsException();
    }

    if (!$accessToken instanceof AccessToken) {
      throw new InvalidCredentialsException();
    }

    return $this->claimsResolver->resolve($oauthClient, $accessToken, $provider, $request->getNonce());
  }
}
