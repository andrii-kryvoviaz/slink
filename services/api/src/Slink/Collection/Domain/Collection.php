<?php

declare(strict_types=1);

namespace Slink\Collection\Domain;

use Slink\Collection\Domain\Enum\ItemType;
use Slink\Collection\Domain\Event\CollectionItemsWereReordered;
use Slink\Collection\Domain\Event\CollectionWasCreated;
use Slink\Collection\Domain\Event\CollectionWasDeleted;
use Slink\Collection\Domain\Event\CollectionWasUpdated;
use Slink\Collection\Domain\Event\ItemWasAddedToCollection;
use Slink\Collection\Domain\Event\ItemWasRemovedFromCollection;
use Slink\Collection\Domain\ValueObject\CollectionDescription;
use Slink\Collection\Domain\ValueObject\CollectionItem;
use Slink\Collection\Domain\ValueObject\CollectionItemSet;
use Slink\Collection\Domain\ValueObject\CollectionName;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Shareable;
use Slink\Shared\Domain\AbstractAggregateRoot;
use Slink\Shared\Domain\Contract\OwnerAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final class Collection extends AbstractAggregateRoot implements OwnerAwareInterface, HasResource, Shareable {
  private Resource $resource;
  private CollectionName $name;
  private CollectionDescription $description;
  private CollectionItemSet $items;
  private ?DateTime $updatedAt = null;

  protected function __construct(ID $id, Resource $resource) {
    parent::__construct($id);
    $this->resource = $resource;
    $this->items = CollectionItemSet::empty();
  }

  public static function create(
    ID $id,
    ID $userId,
    CollectionName $name,
    CollectionDescription $description,
  ): self {
    $now = DateTime::now();
    $collection = new self($id, Resource::create($id, ResourceType::Collection, $userId, $now));

    $collection->recordThat(new CollectionWasCreated(
      $id,
      $userId,
      $name,
      $description,
      $now,
    ));

    return $collection;
  }

  /**
   * @param list<CollectionItem> $items
   */
  public static function fromView(CollectionView $view, array $items): self {
    $collection = new self(ID::fromString($view->getUuid()), $view->resource());
    $collection->name = CollectionName::fromStored($view->getName());
    $collection->description = CollectionDescription::fromStored($view->getDescription());
    $collection->updatedAt = $view->getUpdatedAt();
    $collection->items = CollectionItemSet::create($items);

    return $collection;
  }

  public function update(CollectionName $name, CollectionDescription $description): void {
    $this->recordThat(new CollectionWasUpdated(
      $this->aggregateRootId(),
      $name,
      $description,
      DateTime::now(),
    ));
  }

  public function delete(): void {
    $this->recordThat(new CollectionWasDeleted(
      $this->aggregateRootId(),
      DateTime::now(),
    ));
  }

  public function addItem(ID $itemId, ItemType $itemType): void {
    if ($this->items->contains($itemId)) {
      return;
    }

    $addedAt = DateTime::now();
    $item = CollectionItem::create($itemId, $itemType, (float) $addedAt->format('U.u'), $addedAt);

    $this->recordThat(new ItemWasAddedToCollection(
      $this->aggregateRootId(),
      $item,
    ));
  }

  public function removeItem(ID $itemId): void {
    if (!$this->items->contains($itemId)) {
      return;
    }

    $this->recordThat(new ItemWasRemovedFromCollection(
      $this->aggregateRootId(),
      $itemId,
    ));
  }

  /**
   * @param array<string> $orderedItemIds
   */
  public function reorderItems(array $orderedItemIds): void {
    $this->recordThat(new CollectionItemsWereReordered(
      $this->aggregateRootId(),
      array_map(
        static fn(CollectionItem $item): string => $item->getItemId()->toString(),
        $this->items->reorder($orderedItemIds)->getItems(),
      ),
    ));
  }

  protected function applyCollectionWasCreated(CollectionWasCreated $event): void {
    $this->name = $event->name;
    $this->description = $event->description;
  }

  protected function applyCollectionWasUpdated(CollectionWasUpdated $event): void {
    $this->name = $event->name;
    $this->description = $event->description;
    $this->updatedAt = $event->updatedAt;
  }

  protected function applyItemWasAddedToCollection(ItemWasAddedToCollection $event): void {
    $this->items = $this->items->add($event->item);
  }

  protected function applyItemWasRemovedFromCollection(ItemWasRemovedFromCollection $event): void {
    $this->items = $this->items->remove($event->itemId);
  }

  protected function applyCollectionItemsWereReordered(CollectionItemsWereReordered $event): void {
    $this->items = $this->items->reorder($event->orderedItemIds);
  }

  public function resource(): Resource {
    return $this->resource;
  }

  public function getUserId(): ID {
    return $this->resource->ownerId() ?? throw new \LogicException('Collection has no owner.');
  }

  public function getName(): CollectionName {
    return $this->name;
  }

  public function getDescription(): CollectionDescription {
    return $this->description;
  }

  public function getItems(): CollectionItemSet {
    return $this->items;
  }

  public function getCreatedAt(): DateTime {
    return $this->resource->createdAt();
  }

  public function getUpdatedAt(): ?DateTime {
    return $this->updatedAt;
  }

  public function isOwnedBy(?ID $userId): bool {
    return $this->resource->isOwnedBy($userId);
  }
}
