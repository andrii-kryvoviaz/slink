<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\SsoLink;

use Psr\Log\LoggerInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\User\Application\Service\Session;
use Slink\User\Domain\Contracts\OAuthLinkManagerInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Exception\InvalidPasswordException;
use Slink\User\Domain\Exception\OAuthLinkExpiredException;
use Slink\User\Domain\Repository\OAuthLinkRepositoryInterface;
use Slink\User\Domain\Repository\OAuthProviderRepositoryInterface;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\Auth\TokenPair;
use Slink\User\Domain\ValueObject\OAuth\LinkToken;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\PendingLink;

final readonly class SsoLinkHandler implements CommandHandlerInterface {
  public function __construct(
    private OAuthLinkManagerInterface $linkManager,
    private UserStoreRepositoryInterface $userStore,
    private OAuthLinkRepositoryInterface $linkRepository,
    private OAuthProviderRepositoryInterface $providerRepository,
    private Session $session,
    private LoggerInterface $logger,
  ) {}

  public function __invoke(SsoLinkCommand $command): TokenPair {
    $token = LinkToken::fromString($command->getToken());
    $link = $this->attempt($token);
    $identity = $link->getIdentity();
    $user = $this->userStore->get($link->getUserId());

    if (!$user->isClaimableBy($identity) || !$this->isLinkable($identity)) {
      $this->linkManager->forget($token);
      $this->reject('account or provider changed');
    }

    $this->confirm($user, $link, $command->getPassword());

    $user->link($identity);
    $this->userStore->store($user);
    $this->linkManager->forget($token);

    $user->authenticate();

    return $this->session->open($user);
  }

  private function attempt(#[\SensitiveParameter] LinkToken $token): PendingLink {
    try {
      return $this->linkManager->attempt($token);
    } catch (OAuthLinkExpiredException) {
      $this->reject('unknown link');
    }
  }

  private function isLinkable(OAuthIdentity $identity): bool {
    $subject = $identity->getSubject();

    return $this->providerRepository->findByProvider($subject->getProvider())?->isEnabled() === true
      && $this->linkRepository->findBySubject($subject) === null;
  }

  private function confirm(
    User $user,
    PendingLink $link,
    #[\SensitiveParameter] string $password,
  ): void {
    try {
      $user->confirm($password);
    } catch (InvalidPasswordException $exception) {
      if ($link->isExhausted()) {
        $this->reject('too many attempts');
      }

      throw $exception;
    }
  }

  private function reject(string $reason): never {
    $this->logger->notice('SSO link rejected', ['reason' => $reason]);

    throw new InvalidCredentialsException('Sign-in could not be completed. Please start again.');
  }
}
