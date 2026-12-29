<?php

declare(strict_types=1);

namespace Slink\User\Application\Service;

use Slink\Shared\Application\Persistence\TransactionInterface;
use Slink\User\Domain\Contracts\AuthProviderInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Exception\UserPendingApprovalException;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\Auth\HashedRefreshToken;
use Slink\User\Domain\ValueObject\Auth\TokenPair;

final readonly class Session {
  public function __construct(
    private UserStoreRepositoryInterface $userStore,
    private AuthProviderInterface $authProvider,
    private TransactionInterface $transaction,
  ) {}

  public function open(User $user): TokenPair {
    if ($user->getStatus()->isBlocked()) {
      throw new InvalidCredentialsException();
    }

    if ($user->getStatus()->isInactive()) {
      throw new UserPendingApprovalException($user->getIdentifier());
    }

    $tokenPair = $this->authProvider->generateTokenPair($user);
    $user->refreshToken->issue(HashedRefreshToken::encode($tokenPair->getRefreshToken()));

    $this->transaction->run(function () use ($user): void {
      if ($this->userStore->isRevoked($user)) {
        throw new InvalidCredentialsException();
      }

      $this->userStore->store($user);
    });

    return $tokenPair;
  }
}
