<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Enum\ResourceFeedEventType;
use Slink\Feed\Domain\Event\CollectionsWereChanged;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Infrastructure\Message\ResourceFeedChanged;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Event\MediaPosterWasUpdated;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\MessageBus\Event\AbstractEventConsumer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsEntityListener(event: Events::postPersist, method: 'postPersistItem', entity: Item::class, entityManager: 'read_model')]
#[AsEntityListener(event: Events::postUpdate, method: 'postUpdate', entity: MediaView::class, entityManager: 'read_model')]
#[AsEntityListener(event: Events::postUpdate, method: 'postUpdateCollection', entity: CollectionView::class, entityManager: 'read_model')]
#[AsEntityListener(event: Events::postPersist, method: 'postPersistBookmark', entity: BookmarkView::class, entityManager: 'read_model')]
#[AsEntityListener(event: Events::postRemove, method: 'postRemoveBookmark', entity: BookmarkView::class, entityManager: 'read_model')]
#[AsDoctrineListener(event: Events::onFlush, connection: 'read_model')]
#[AsDoctrineListener(event: Events::postFlush, connection: 'read_model')]
final class ResourceFeedChangeListener extends AbstractEventConsumer {
  /** @var list<string> */
  private array $changedCollections = [];

  public function __construct(
    #[Autowire(service: 'messenger.bus.feed')]
    private readonly MessageBusInterface $messageBus,
    private readonly VisibilityInterface $visibility,
    private readonly ItemRepositoryInterface $items,
  ) {
  }

  public function postPersistItem(Item $item, PostPersistEventArgs $args): void {
    if ($item->isExplore() && $item->getResource() !== null) {
      $this->enqueue($item->getResourceId(), $item->getResourceType(), ResourceFeedEventType::Added);
    }
  }

  public function postUpdate(MediaView $media, PostUpdateEventArgs $args): void {
    /** @var \Doctrine\ORM\EntityManagerInterface $em */
    $em = $args->getObjectManager();
    /** @var array<string, array{0: mixed, 1: mixed}> $changeSet */
    $changeSet = $em->getUnitOfWork()->getEntityChangeSet($media);

    if ($this->hasRelevantChanges($changeSet)) {
      $this->enqueueForPublicId($media->getUuid(), $media->getResource()->getType(), ResourceFeedEventType::Updated);
    }
  }

  public function handleMediaPosterWasUpdated(MediaPosterWasUpdated $event): void {
    if ($event->poster !== Poster::Ready) {
      return;
    }

    $this->enqueueForPublicId($event->id->toString(), ResourceType::Video, ResourceFeedEventType::Updated);
  }

  public function postUpdateCollection(CollectionView $collection, PostUpdateEventArgs $args): void {
    /** @var \Doctrine\ORM\EntityManagerInterface $em */
    $em = $args->getObjectManager();
    $changeSet = $em->getUnitOfWork()->getEntityChangeSet($collection);

    if (isset($changeSet['name']) || isset($changeSet['description']) || isset($changeSet['updatedAt'])) {
      $this->enqueueForPublicId($collection->getUuid(), ResourceType::Collection, ResourceFeedEventType::Updated);
    }
  }

  public function postPersistBookmark(BookmarkView $bookmark, PostPersistEventArgs $args): void {
    $this->enqueueForPublicId($bookmark->getResourceId(), $bookmark->getResource()->getType(), ResourceFeedEventType::Updated);
  }

  public function postRemoveBookmark(BookmarkView $bookmark, PostRemoveEventArgs $args): void {
    $this->enqueueForPublicId($bookmark->getResourceId(), $bookmark->getResource()->getType(), ResourceFeedEventType::Updated);
  }

  public function onFlush(OnFlushEventArgs $args): void {
    $em = $args->getObjectManager();

    foreach ($em->getUnitOfWork()->getScheduledEntityDeletions() as $entity) {
      if ($entity instanceof MediaView || $entity instanceof CollectionView) {
        $this->withdraw($entity->getUuid(), $entity->getResource()->getType());
      }

      if ($entity instanceof Item && $entity->isExplore() && $entity->getResource() !== null) {
        $this->withdraw($entity->getResourceId(), $entity->getResourceType());
      }
    }

    $this->changedCollections = $this->collectionsChangedIn($em);
  }

  public function postFlush(): void {
    $changed = $this->changedCollections;
    $this->changedCollections = [];

    $this->announce(new CollectionsWereChanged($changed));
  }

  #[AsEventListener]
  public function announce(CollectionsWereChanged $event): void {
    foreach ($this->visibility->among($event->ids) as $collectionId) {
      $this->enqueue($collectionId, ResourceType::Collection, ResourceFeedEventType::Updated);
    }
  }

  /**
   * @return list<string>
   */
  private function collectionsChangedIn(EntityManagerInterface $em): array {
    $unitOfWork = $em->getUnitOfWork();
    $collections = [];
    $deletedMedia = [];

    foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityDeletions()] as $entity) {
      if ($entity instanceof Item && !$entity->isExplore() && $entity->getResource() !== null) {
        $collections[] = $entity->getRoot()->getUuid();
      }

      if ($entity instanceof MediaView && $unitOfWork->isScheduledForDelete($entity)) {
        $deletedMedia[] = $entity->getUuid();
      }
    }

    return array_values(array_unique([...$collections, ...$this->collectionsHolding($deletedMedia, $em)]));
  }

  /**
   * @param list<string> $mediaIds
   * @return list<string>
   */
  private function collectionsHolding(array $mediaIds, EntityManagerInterface $em): array {
    if ($mediaIds === []) {
      return [];
    }

    $query = $em->createQuery(\sprintf(
      'SELECT DISTINCT root.uuid FROM %s item JOIN item.root root WHERE IDENTITY(item.resource) IN (:mediaIds) AND root.type = :type',
      Item::class,
    ));

    return array_values(array_map(
      static fn (mixed $id): string => (string) $id,
      $query->setParameters(['mediaIds' => $mediaIds, 'type' => FeedType::Collection])->getSingleColumnResult(),
    ));
  }

  private function withdraw(string $resourceId, ResourceType $resourceType): void {
    if ($this->items->withdraw(ID::fromString($resourceId))) {
      $this->enqueue($resourceId, $resourceType, ResourceFeedEventType::Removed);
    }
  }

  /**
   * @param array<string, array{0: mixed, 1: mixed}> $changeSet
   */
  private function hasRelevantChanges(array $changeSet): bool {
    $relevantKeys = ['attributes.description', 'attributes.alt', 'attributes.fileName'];

    foreach ($relevantKeys as $key) {
      if (isset($changeSet[$key])) {
        return true;
      }
    }

    return false;
  }

  private function enqueueForPublicId(string $resourceId, ResourceType $resourceType, ResourceFeedEventType $eventType): void {
    if (!$this->visibility->isPublic(ID::fromString($resourceId))) {
      return;
    }

    $this->enqueue($resourceId, $resourceType, $eventType);
  }

  private function enqueue(string $resourceId, ResourceType $resourceType, ResourceFeedEventType $eventType): void {
    $this->messageBus->dispatch(new ResourceFeedChanged($resourceId, $resourceType, $eventType));
  }
}
