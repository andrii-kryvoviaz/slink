<?php

declare(strict_types=1);

namespace Slink\Notification\Infrastructure\EventListener;

use Slink\Bookmark\Domain\Event\BookmarkWasCreated;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Notification\Domain\Enum\NotificationType;
use Slink\Notification\Domain\Notification;
use Slink\Notification\Domain\Repository\NotificationStoreRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractProjection;

final class BookmarkNotificationListener extends AbstractProjection {
  public function __construct(
    private readonly NotificationStoreRepositoryInterface $notificationStore,
    private readonly ResourceRepositoryInterface $resourceRepository,
  ) {
  }

  public function handleBookmarkWasCreated(BookmarkWasCreated $event): void {
    $resource = $this->resourceRepository->findById($event->resourceId->toString());
    $resourceOwner = $resource?->getUser();

    if ($resourceOwner === null) {
      return;
    }

    $bookmarkUserId = $event->userId->toString();
    $resourceOwnerId = $resourceOwner->getUuid();

    if ($bookmarkUserId === $resourceOwnerId) {
      return;
    }

    $notification = Notification::create(
      ID::generate(),
      ID::fromString($resourceOwnerId),
      NotificationType::ADDED_TO_BOOKMARKS,
      $event->resourceId,
      null,
      $event->userId,
    );

    $this->notificationStore->store($notification);
  }
}
