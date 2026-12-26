<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Command\DeleteCollection;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Image\Application\Command\DeleteImage\DeleteImageCommand;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class DeleteCollectionHandler implements CommandHandlerInterface {
  private const int PAGE_SIZE = 20;

  public function __construct(
    private CollectionStoreRepositoryInterface $collectionStore,
    private ItemRepositoryInterface $items,
    private CommandBusInterface $commandBus,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(DeleteCollectionCommand $command, string $userId): void {
    $collection = $this->collectionStore->get(ID::fromString($command->getId()));

    if (!$this->access->isGranted(ResourceAccess::Delete, $collection->resource())) {
      throw new CollectionAccessDeniedException();
    }

    if ($command->shouldDeleteImages()) {
      $this->deleteImages($command->getId(), $userId);
    }

    $collection->delete();

    $this->collectionStore->store($collection);
  }

  private function deleteImages(string $collectionId, string $userId): void {
    $afterId = null;

    do {
      $page = $this->items->getMediaPage($collectionId, $afterId, self::PAGE_SIZE);
      $last = null;

      foreach ($page as $item) {
        $this->deleteImage($item['resourceId'], $userId);
        $last = $item['uuid'];
      }

      $afterId = $last;
    } while ($afterId !== null);
  }

  private function deleteImage(string $imageId, string $userId): void {
    try {
      $deleteCommand = new DeleteImageCommand(preserveOnDisk: false);
      $this->commandBus->handle($deleteCommand->withContext([
        'id' => $imageId,
        'userId' => $userId,
      ]));
    } catch (NotFoundException|ForbiddenException) {
    }
  }
}
