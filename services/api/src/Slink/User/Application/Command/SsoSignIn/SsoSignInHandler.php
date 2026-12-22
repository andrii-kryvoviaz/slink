<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\SsoSignIn;

use Psr\Log\LoggerInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\User\Application\Service\OAuthUserResolverInterface;
use Slink\User\Domain\Contracts\AuthProviderInterface;
use Slink\User\Domain\Contracts\OAuthAdapterInterface;
use Slink\User\Domain\Contracts\OAuthStateManagerInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Exception\OAuthStateExpiredException;
use Slink\User\Domain\Exception\UserPendingApprovalException;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\ValueObject\Auth\HashedRefreshToken;
use Slink\User\Domain\ValueObject\Auth\TokenPair;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationCode;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationResponse;
use Slink\User\Domain\ValueObject\OAuth\Issuer;
use Slink\User\Domain\ValueObject\OAuth\OAuthContext;
use Slink\User\Domain\ValueObject\OAuth\OAuthState;
use Slink\User\Domain\ValueObject\OAuth\PkceVerifier;

final readonly class SsoSignInHandler implements CommandHandlerInterface {
  public function __construct(
    private OAuthAdapterInterface $oauthAdapter,
    private OAuthStateManagerInterface $stateManager,
    private OAuthUserResolverInterface $userResolver,
    private UserStoreRepositoryInterface $userStore,
    private AuthProviderInterface $authProvider,
    private LoggerInterface $logger,
  ) {}

  public function __invoke(SsoSignInCommand $command): TokenPair {
    $response = $this->response($command);
    $verifier = $this->verifier($command);
    $context = $this->consume($response->getState());

    if (!$context->isBoundTo($verifier)) {
      $this->reject('verifier mismatch');
    }

    $identity = $this->oauthAdapter->exchangeCode($context->getRequest(), $response);

    $user = $this->userResolver->resolve($identity);
    $status = $user->getStatus();

    if ($status->isRestricted() && !$status->isInactive()) {
      throw new InvalidCredentialsException();
    }

    $user->link($identity);

    $this->userStore->store($user);

    if ($status->isInactive()) {
      throw new UserPendingApprovalException($user->getIdentifier());
    }

    $tokenPair = $this->authProvider->generateTokenPair($user);
    $user->refreshToken->issue(HashedRefreshToken::encode($tokenPair->getRefreshToken()));

    $user->authenticate();
    $this->userStore->store($user);

    return $tokenPair;
  }

  private function response(SsoSignInCommand $command): AuthorizationResponse {
    try {
      return AuthorizationResponse::create(
        AuthorizationCode::fromString($command->getCode()),
        OAuthState::fromString($command->getState()),
        Issuer::fromStringOrNull($command->getIss()),
      );
    } catch (InvalidValueObjectException) {
      $this->reject('malformed response');
    }
  }

  private function verifier(SsoSignInCommand $command): PkceVerifier {
    try {
      return PkceVerifier::fromString($command->getCodeVerifier());
    } catch (InvalidValueObjectException) {
      $this->reject('malformed verifier');
    }
  }

  private function consume(OAuthState $state): OAuthContext {
    try {
      return $this->stateManager->consume($state);
    } catch (OAuthStateExpiredException) {
      $this->reject('unknown state');
    }
  }

  private function reject(string $reason): never {
    $this->logger->notice('SSO callback rejected', ['reason' => $reason]);

    throw new InvalidCredentialsException('Sign-in could not be completed. Please start again.');
  }
}
