<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Command\AddItemToCollection;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class AddItemToCollectionHandler implements CommandHandlerInterface {
  public function __construct(
    private CollectionStoreRepositoryInterface $collectionStore,
    private ImageStoreRepositoryInterface $imageStore,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(AddItemToCollectionCommand $command, string $userId): void {
    $collection = $this->collectionStore->get(ID::fromString($command->getCollectionId()));

    if (!$this->access->isGranted(ResourceAccess::ManageItems, $collection->resource())) {
      throw new CollectionAccessDeniedException();
    }

    $itemId = ID::fromString($command->getItemId());
    $image = $this->imageStore->get($itemId);

    if (!$this->access->isGranted(ResourceAccess::Edit, $image->resource())) {
      throw new ForbiddenException();
    }

    $collection->addItem($itemId, $command->getItemType());

    $this->collectionStore->store($collection);
  }
}
