<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\CreateApiKey;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Service\TokenRevocationInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;

final readonly class CreateApiKeyHandler implements CommandHandlerInterface {
  public function __construct(
    private UserStoreRepositoryInterface $userRepository,
    private TokenRevocationInterface $revocation,
    private EntityManagerInterface $entityManager,
  ) {}

  public function __invoke(CreateApiKeyCommand $command, string $userId): string {
    $user = $this->userRepository->get(ID::fromString($userId));
    
    $key = $user->createApiKey($command->getId(), $command->getName(), $command->getExpiresAt());
    
    $this->entityManager->getConnection()->transactional(function () use ($user): void {
      $this->userRepository->store($user);
      $this->entityManager->flush();

      if ($this->revocation->isSessionRevoked()) {
        throw new InvalidCredentialsException('Your session has ended. Please sign in again.');
      }
    });
    
    return $key;
  }
}
