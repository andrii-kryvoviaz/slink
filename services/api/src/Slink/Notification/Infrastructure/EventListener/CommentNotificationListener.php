<?php

declare(strict_types=1);

namespace Slink\Notification\Infrastructure\EventListener;

use Slink\Comment\Domain\Event\CommentWasCreated;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Notification\Domain\Enum\NotificationType;
use Slink\Notification\Domain\Notification;
use Slink\Notification\Domain\Repository\NotificationStoreRepositoryInterface;
use Slink\Notification\Domain\Service\CommentReferenceResolverInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractProjection;

final class CommentNotificationListener extends AbstractProjection {
  public function __construct(
    private readonly NotificationStoreRepositoryInterface $notificationStore,
    private readonly ResourceRepositoryInterface $resourceRepository,
    private readonly CommentReferenceResolverInterface $commentReferenceResolver,
  ) {
  }

  public function handleCommentWasCreated(CommentWasCreated $event): void {
    $resourceOwner = $this->resourceRepository->findById($event->resourceId->toString())?->getUser();

    if ($resourceOwner === null) {
      return;
    }

    $commentAuthorId = $event->userId->toString();
    $resourceOwnerId = $resourceOwner->getUuid();
    $referencedCommentAuthorId = null;

    if ($event->referencedCommentId !== null) {
      $referencedCommentAuthorId = $this->notifyReferencedCommentAuthor($event, $commentAuthorId);
    }

    if ($commentAuthorId !== $resourceOwnerId && $resourceOwnerId !== $referencedCommentAuthorId) {
      $this->notifyResourceOwner($event, $resourceOwnerId);
    }
  }

  private function notifyResourceOwner(CommentWasCreated $event, string $resourceOwnerId): void {
    $notification = Notification::create(
      ID::generate(),
      ID::fromString($resourceOwnerId),
      NotificationType::COMMENT,
      $event->resourceId,
      $event->id,
      $event->userId,
    );

    $this->notificationStore->store($notification);
  }

  private function notifyReferencedCommentAuthor(CommentWasCreated $event, string $commentAuthorId): ?string {
    if ($event->referencedCommentId === null) {
      return null;
    }

    $referencedAuthorId = $this->commentReferenceResolver->getCommentAuthorId(
      $event->referencedCommentId->toString()
    );

    if ($referencedAuthorId === null || $referencedAuthorId === $commentAuthorId) {
      return null;
    }

    $notification = Notification::create(
      ID::generate(),
      ID::fromString($referencedAuthorId),
      NotificationType::COMMENT_REPLY,
      $event->resourceId,
      $event->id,
      $event->userId,
    );

    $this->notificationStore->store($notification);

    return $referencedAuthorId;
  }
}
