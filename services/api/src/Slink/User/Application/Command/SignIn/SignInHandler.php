<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\SignIn;

use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\User\Application\Service\Session;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Repository\UserRepositoryInterface;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\ValueObject\Auth\TokenPair;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\Username;

final readonly class SignInHandler implements CommandHandlerInterface {
  public function __construct(
    private UserRepositoryInterface $userRepository,
    private UserStoreRepositoryInterface $userStore,
    private Session $session,
  ) {
  }
  
  /**
   * @throws DateTimeException
   */
  public function __invoke(SignInCommand $command): TokenPair {
    $username = Email::fromStringOrNull($command->getUsername()) ?? Username::fromString($command->getUsername());
    $password = $this->userRepository->findPassword($username);
    
    if($password === null || !$password->match($command->getPassword())) {
      throw new InvalidCredentialsException();
    }
    
    $user = $this->userStore->getByUsername($username);
    
    if($user === null) {
      throw new InvalidCredentialsException();
    }
    
    if($user->getStatus()->isRestricted()) {
      throw new InvalidCredentialsException();
    }
    
    $user->signIn($password);
    
    return $this->session->open($user);
  }
}