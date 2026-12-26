<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia\Operation;

use Slink\Feed\Application\Command\AddItems\AddItemsCommand;
use Slink\Feed\Application\Command\AddItems\AddItemsHandler;
use Slink\Feed\Application\Command\RemoveItems\RemoveItemsCommand;
use Slink\Feed\Application\Command\RemoveItems\RemoveItemsHandler;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Media\Domain\Media;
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

  public function supports(BatchReassignMediaCommand $command, string $mediaId): bool {
    return $command->getCollectionIdsForImage($mediaId) !== null;
  }

  public function apply(Media $media, BatchReassignMediaCommand $command, string $mediaId, ID $userId): void {
    $desiredIds = $command->getCollectionIdsForImage($mediaId);
    if ($desiredIds === null) {
      return;
    }

    $currentIds = $this->items->getCollectionIdsByImageIds([$mediaId])[$mediaId] ?? [];
    $actorId = $userId->toString();

    foreach (array_diff($desiredIds, $currentIds) as $collectionId) {
      $this->attempt(function () use ($collectionId, $mediaId, $actorId): void {
        ($this->addItems)(new AddItemsCommand($collectionId, [$mediaId]), $actorId);
      });
    }

    foreach (array_diff($currentIds, $desiredIds) as $collectionId) {
      $this->attempt(function () use ($collectionId, $mediaId, $actorId): void {
        ($this->removeItems)(new RemoveItemsCommand($collectionId, [$mediaId]), $actorId);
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
