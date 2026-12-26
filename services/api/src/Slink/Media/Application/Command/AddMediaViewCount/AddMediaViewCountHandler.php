<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\AddMediaViewCount;

use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class AddMediaViewCountHandler implements CommandHandlerInterface {
  
  public function __construct(private ResourceRepositoryInterface $resourceRepository) {
  }
  
  public function __invoke(AddMediaViewCountCommand $command, ?string $userId = null): void {
    $mediaId = ID::fromString($command->getId());
    $viewerId = $userId !== null ? ID::fromString($userId) : null;

    $this->resourceRepository->countView($mediaId, $viewerId);
  }
}
