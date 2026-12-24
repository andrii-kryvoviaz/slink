<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\SsoSignIn;

use Psr\Log\LoggerInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Service\OAuthUserResolverInterface;
use Slink\User\Application\Service\Session;
use Slink\User\Domain\Contracts\OAuthAdapterInterface;
use Slink\User\Domain\Contracts\OAuthLinkManagerInterface;
use Slink\User\Domain\Contracts\OAuthStateManagerInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Exception\OAuthLinkRequiredException;
use Slink\User\Domain\Exception\OAuthStateExpiredException;
use Slink\User\Domain\Repository\UserRepositoryInterface;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\Auth\TokenPair;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationCode;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationResponse;
use Slink\User\Domain\ValueObject\OAuth\Issuer;
use Slink\User\Domain\ValueObject\OAuth\OAuthContext;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\OAuthState;
use Slink\User\Domain\ValueObject\OAuth\PendingLink;
use Slink\User\Domain\ValueObject\OAuth\PkceVerifier;

final readonly class SsoSignInHandler implements CommandHandlerInterface {
  public function __construct(
    private OAuthAdapterInterface $oauthAdapter,
    private OAuthStateManagerInterface $stateManager,
    private OAuthLinkManagerInterface $linkManager,
    private OAuthUserResolverInterface $userResolver,
    private UserRepositoryInterface $userRepository,
    private UserStoreRepositoryInterface $userStore,
    private Session $session,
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

    if ($user->getStatus()->isBlocked()) {
      throw new InvalidCredentialsException();
    }

    if ($user->needsConfirmation($identity) && $this->hasPassword($user)) {
      throw $this->confirmation($user, $identity);
    }

    $user->link($identity);
    $this->userStore->store($user);

    $user->authenticate();

    return $this->session->open($user);
  }

  private function hasPassword(User $user): bool {
    return $this->userRepository->findPassword($user->getEmail())?->exists() ?? true;
  }

  private function confirmation(User $user, OAuthIdentity $identity): OAuthLinkRequiredException {
    $link = PendingLink::create(ID::fromString($user->getIdentifier()), $identity);

    return new OAuthLinkRequiredException($this->linkManager->store($link), $user->getEmail());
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
