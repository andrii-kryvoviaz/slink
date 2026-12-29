<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\CreateApiKey;

use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Application\Persistence\Transactional;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Service\TokenRevocationInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;

#[Transactional]
final readonly class CreateApiKeyHandler implements CommandHandlerInterface {
  public function __construct(
    private UserStoreRepositoryInterface $userRepository,
    private TokenRevocationInterface $revocation,
  ) {}

  public function __invoke(CreateApiKeyCommand $command, string $userId): string {
    $user = $this->userRepository->get(ID::fromString($userId));

    if ($this->revocation->isSessionRevoked()) {
      throw new InvalidCredentialsException('Your session has ended. Please sign in again.');
    }

    $key = $user->createApiKey($command->getId(), $command->getName(), $command->getExpiresAt());
    $this->userRepository->store($user);

    return $key;
  }
}
