<?php

declare(strict_types=1);

namespace Slink\Collection\Domain;

use Slink\Collection\Domain\Event\CollectionWasCreated;
use Slink\Collection\Domain\Event\CollectionWasDeleted;
use Slink\Collection\Domain\Event\CollectionWasUpdated;
use Slink\Collection\Domain\ValueObject\CollectionDescription;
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
  private ?DateTime $updatedAt = null;

  protected function __construct(ID $id, Resource $resource) {
    parent::__construct($id);
    $this->resource = $resource;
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

  public static function fromView(CollectionView $view): self {
    $collection = new self(ID::fromString($view->getUuid()), $view->resource());
    $collection->name = CollectionName::fromStored($view->getName());
    $collection->description = CollectionDescription::fromStored($view->getDescription());
    $collection->updatedAt = $view->getUpdatedAt();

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

  protected function applyCollectionWasCreated(CollectionWasCreated $event): void {
    $this->name = $event->name;
    $this->description = $event->description;
  }

  protected function applyCollectionWasUpdated(CollectionWasUpdated $event): void {
    $this->name = $event->name;
    $this->description = $event->description;
    $this->updatedAt = $event->updatedAt;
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
