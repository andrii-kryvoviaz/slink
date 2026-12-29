<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\RefreshToken;

use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Application\Persistence\Transactional;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\User\Domain\Contracts\AuthProviderInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Repository\RefreshTokenRepositoryInterface;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\ValueObject\Auth\HashedRefreshToken;
use Slink\User\Domain\ValueObject\Auth\TokenPair;

#[Transactional]
final readonly class RefreshTokenHandler implements CommandHandlerInterface {
  
  public function __construct(
    private UserStoreRepositoryInterface $userStore,
    private AuthProviderInterface $authenticationProvider,
    private RefreshTokenRepositoryInterface $refreshTokenRepository,
  ) {}
  
  /**
   * @throws DateTimeException
   */
  public function __invoke(RefreshTokenCommand $command): TokenPair {
    $currentHashedRefreshToken = HashedRefreshToken::encode($command->getRefreshToken());
    $user = $this->userStore->getByRefreshToken($currentHashedRefreshToken);
    
    if($user === null) {
      throw new InvalidCredentialsException('Invalid refresh token');
    }
    
    if($user->getStatus()->isRestricted()) {
      throw new InvalidCredentialsException('User is restricted');
    }
    
    if(!$this->refreshTokenRepository->claim($currentHashedRefreshToken->toString())) {
      throw new InvalidCredentialsException('Invalid refresh token');
    }

    $tokenPair = $this->authenticationProvider->generateTokenPair($user);
    $user->refreshToken->rotate($currentHashedRefreshToken, HashedRefreshToken::encode($tokenPair->getRefreshToken()));
    $this->userStore->store($user);

    return $tokenPair;
  }
}
