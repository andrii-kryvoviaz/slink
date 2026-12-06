<?php

declare(strict_types=1);

namespace Slink\User\Application\Command\RevokeApiKey;

use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Exception\ApiKeyNotFoundException;
use Slink\User\Domain\Repository\ApiKeyRepositoryInterface;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;

final readonly class RevokeApiKeyHandler implements CommandHandlerInterface {
  public function __construct(
    private UserStoreRepositoryInterface $userRepository,
    private ApiKeyRepositoryInterface $apiKeyRepository
  ) {}

  public function __invoke(RevokeApiKeyCommand $command, string $userId): void {
    $id = ID::fromString($userId);
    $key = $this->apiKeyRepository->findById($command->getKeyId());

    if ($key === null || !$key->isOwnedBy($id)) {
      throw new ApiKeyNotFoundException();
    }

    $user = $this->userRepository->get($id);
    
    $user->revokeApiKey($command->getKeyId());
    
    $this->userRepository->store($user);
  }
}
