<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\ReadModel\Projection;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Collection\Domain\Event\CollectionWasCreated;
use Slink\Collection\Domain\Event\CollectionWasDeleted;
use Slink\Collection\Domain\Event\CollectionWasUpdated;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\Repository\ResourceRepository;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractProjection;
use Slink\User\Infrastructure\ReadModel\View\UserView;

final class CollectionProjection extends AbstractProjection {
  public function __construct(
    private readonly CollectionRepositoryInterface $collectionRepository,
    private readonly FeedRepositoryInterface $feedRepository,
    private readonly EntityManagerInterface $em,
    private readonly ResourceRepository $resourceRepository,
  ) {
  }

  public function handleCollectionWasCreated(CollectionWasCreated $event): void {
    $resource = new ResourceView(
      $event->id->toString(),
      ResourceType::Collection,
      $this->em->getReference(UserView::class, $event->userId->toString()),
      0,
      $event->createdAt,
    );
    $collection = new CollectionView(
      $event->id->toString(),
      $resource,
      $event->name->toString(),
      $event->description->toString(),
    );

    $this->resourceRepository->add($resource);
    $this->collectionRepository->add($collection);
    $this->feedRepository->add(Feed::collection($event->id->toString()));
  }

  public function handleCollectionWasUpdated(CollectionWasUpdated $event): void {
    $collection = $this->collectionRepository->oneById($event->id->toString());

    $collection->updateDetails(
      $event->name->toString(),
      $event->description->toString(),
      $event->updatedAt,
    );
  }

  public function handleCollectionWasDeleted(CollectionWasDeleted $event): void {
    $collection = $this->collectionRepository->findById($event->id->toString());

    if ($collection !== null) {
      $this->collectionRepository->remove($collection);
      $this->resourceRepository->remove($collection->getResource());
    }

    $feed = $this->feedRepository->findById($event->id->toString());

    if ($feed !== null) {
      $this->feedRepository->remove($feed);
    }
  }
}
