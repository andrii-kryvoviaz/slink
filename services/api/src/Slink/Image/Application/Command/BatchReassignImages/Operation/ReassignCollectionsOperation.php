<?php

declare(strict_types=1);

namespace Slink\Image\Application\Command\BatchReassignImages\Operation;

use Slink\Feed\Application\Command\AddItems\AddItemsCommand;
use Slink\Feed\Application\Command\AddItems\AddItemsHandler;
use Slink\Feed\Application\Command\RemoveItems\RemoveItemsCommand;
use Slink\Feed\Application\Command\RemoveItems\RemoveItemsHandler;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Image\Application\Command\BatchReassignImages\BatchReassignImagesCommand;
use Slink\Image\Domain\Image;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('batch_reassign.operation')]
final class ReassignCollectionsOperation implements BatchReassignOperationInterface {
  public function __construct(
    private readonly ItemRepositoryInterface $items,
    private readonly AddItemsHandler $addItems,
    private readonly RemoveItemsHandler $removeItems,
  ) {}

  public function supports(BatchReassignImagesCommand $command, string $imageId): bool {
    return $command->getCollectionIdsForImage($imageId) !== null;
  }

  public function apply(Image $image, BatchReassignImagesCommand $command, string $imageId, ID $userId): void {
    $desiredIds = $command->getCollectionIdsForImage($imageId);
    if ($desiredIds === null) {
      return;
    }

    $currentIds = $this->items->getCollectionIdsByImageIds([$imageId])[$imageId] ?? [];
    $actorId = $userId->toString();

    foreach (array_diff($desiredIds, $currentIds) as $collectionId) {
      $this->attempt(function () use ($collectionId, $imageId, $actorId): void {
        ($this->addItems)(new AddItemsCommand($collectionId, [$imageId]), $actorId);
      });
    }

    foreach (array_diff($currentIds, $desiredIds) as $collectionId) {
      $this->attempt(function () use ($collectionId, $imageId, $actorId): void {
        ($this->removeItems)(new RemoveItemsCommand($collectionId, [$imageId]), $actorId);
      });
    }
  }

  /**
   * @param \Closure(): void $change
   */
  private function attempt(\Closure $change): void {
    try {
      $change();
    } catch (NotFoundException|ForbiddenException) {
    }
  }
}
