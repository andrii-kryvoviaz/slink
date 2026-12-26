<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Image\Domain\Enum\ImageFeedEventType;
use Slink\Image\Infrastructure\Message\ImageFeedChanged;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsEntityListener(event: Events::postPersist, method: 'postPersistItem', entity: Item::class, entityManager: 'read_model')]
#[AsEntityListener(event: Events::postUpdate, method: 'postUpdate', entity: ImageView::class, entityManager: 'read_model')]
#[AsEntityListener(event: Events::postUpdate, method: 'postUpdateCollection', entity: CollectionView::class, entityManager: 'read_model')]
#[AsEntityListener(event: Events::postPersist, method: 'postPersistBookmark', entity: BookmarkView::class, entityManager: 'read_model')]
#[AsEntityListener(event: Events::postRemove, method: 'postRemoveBookmark', entity: BookmarkView::class, entityManager: 'read_model')]
#[AsDoctrineListener(event: Events::onFlush, connection: 'read_model')]
final readonly class ImageFeedChangeListener {
  public function __construct(
    #[Autowire(service: 'messenger.bus.feed')]
    private MessageBusInterface $messageBus,
    private VisibilityInterface $visibility,
    private ItemRepositoryInterface $items,
  ) {
  }

  public function postPersistItem(Item $item, PostPersistEventArgs $args): void {
    if ($item->isExplore() && $item->getResource() !== null) {
      $this->enqueue($item->getResourceId(), $item->getResourceType(), ImageFeedEventType::Added);
    }
  }

  public function postUpdate(ImageView $image, PostUpdateEventArgs $args): void {
    /** @var \Doctrine\ORM\EntityManagerInterface $em */
    $em = $args->getObjectManager();
    /** @var array<string, array{0: mixed, 1: mixed}> $changeSet */
    $changeSet = $em->getUnitOfWork()->getEntityChangeSet($image);

    if ($this->hasRelevantChanges($changeSet)) {
      $this->enqueueForPublicId($image->getUuid(), ResourceType::Image, ImageFeedEventType::Updated);
    }
  }

  public function postUpdateCollection(CollectionView $collection, PostUpdateEventArgs $args): void {
    /** @var \Doctrine\ORM\EntityManagerInterface $em */
    $em = $args->getObjectManager();
    $changeSet = $em->getUnitOfWork()->getEntityChangeSet($collection);

    if (isset($changeSet['name']) || isset($changeSet['description'])) {
      $this->enqueueForPublicId($collection->getUuid(), ResourceType::Collection, ImageFeedEventType::Updated);
    }
  }

  public function postPersistBookmark(BookmarkView $bookmark, PostPersistEventArgs $args): void {
    $this->enqueueForPublicId($bookmark->getResourceId(), $bookmark->getResource()->getType(), ImageFeedEventType::Updated);
  }

  public function postRemoveBookmark(BookmarkView $bookmark, PostRemoveEventArgs $args): void {
    $this->enqueueForPublicId($bookmark->getResourceId(), $bookmark->getResource()->getType(), ImageFeedEventType::Updated);
  }

  public function onFlush(OnFlushEventArgs $args): void {
    $em = $args->getObjectManager();

    foreach ($em->getUnitOfWork()->getScheduledEntityDeletions() as $entity) {
      if ($entity instanceof ImageView) {
        $this->withdraw($entity->getUuid(), ResourceType::Image);
      }

      if ($entity instanceof CollectionView) {
        $this->withdraw($entity->getUuid(), ResourceType::Collection);
      }

      if ($entity instanceof Item && $entity->isExplore() && $entity->getResource() !== null) {
        $this->withdraw($entity->getResourceId(), $entity->getResourceType());
      }
    }
  }

  private function withdraw(string $resourceId, ResourceType $resourceType): void {
    if ($this->items->withdraw(ID::fromString($resourceId))) {
      $this->enqueue($resourceId, $resourceType, ImageFeedEventType::Removed);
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

  private function enqueueForPublicId(string $resourceId, ResourceType $resourceType, ImageFeedEventType $eventType): void {
    if (!$this->visibility->isPublic(ID::fromString($resourceId))) {
      return;
    }

    $this->enqueue($resourceId, $resourceType, $eventType);
  }

  private function enqueue(string $resourceId, ResourceType $resourceType, ImageFeedEventType $eventType): void {
    $this->messageBus->dispatch(new ImageFeedChanged($resourceId, $resourceType, $eventType));
  }
}
