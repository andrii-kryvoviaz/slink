<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Command\DeleteCollection;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Feed\Application\Service\Explore;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Media\Application\Command\DeleteMedia\DeleteMediaCommand;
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
    private ContentRepositoryInterface $items,
    private CommandBusInterface $commandBus,
    private AuthorizationCheckerInterface $access,
    private Explore $explore,
  ) {
  }

  public function __invoke(DeleteCollectionCommand $command): void {
    $collection = $this->collectionStore->get(ID::fromString($command->getId()));

    if (!$this->access->isGranted(ResourceAccess::Delete, $collection->resource())) {
      throw new CollectionAccessDeniedException();
    }

    if ($command->shouldDeleteImages()) {
      $this->explore->remove(ID::fromString($command->getId()));
      $this->deleteImages($command->getId());
    }

    $collection->delete();

    $this->collectionStore->store($collection);
  }

  private function deleteImages(string $collectionId): void {
    $afterId = null;

    do {
      $page = $this->items->getMediaPage($collectionId, $afterId, self::PAGE_SIZE);
      $last = null;

      foreach ($page as $item) {
        $this->deleteImage($item['resourceId']);
        $last = $item['uuid'];
      }

      $afterId = $last;
    } while ($afterId !== null);
  }

  private function deleteImage(string $imageId): void {
    try {
      $deleteCommand = new DeleteMediaCommand(preserveOnDisk: false);
      $this->commandBus->handle($deleteCommand->withContext([
        'id' => $imageId,
      ]));
    } catch (NotFoundException|ForbiddenException) {
    }
  }
}
