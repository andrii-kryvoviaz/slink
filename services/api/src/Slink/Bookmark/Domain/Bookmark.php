<?php

declare(strict_types=1);

namespace Slink\Bookmark\Domain;

use Slink\Bookmark\Domain\Context\BookmarkCreationContext;
use Slink\Bookmark\Domain\Event\BookmarkWasCreated;
use Slink\Bookmark\Domain\Event\BookmarkWasRemoved;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Shared\Domain\AbstractAggregateRoot;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final class Bookmark extends AbstractAggregateRoot {
  private ID $resourceId;
  private ID $userId;
  private DateTime $createdAt;

  public static function create(
    ID $id,
    ID $resourceId,
    ID $userId,
    BookmarkCreationContext $context,
  ): self {
    $context->selfBookmarkSpecification->ensureNotSelfBookmark($resourceId, $userId);
    $context->publicImageBookmarkSpecification->ensureResourceIsPublic($resourceId);

    $bookmark = new self($id);
    $now = DateTime::now();

    $bookmark->recordThat(new BookmarkWasCreated(
      $id,
      $resourceId,
      $userId,
      $now,
    ));

    return $bookmark;
  }

  public static function fromView(BookmarkView $view): self {
    $bookmark = new self(ID::fromString($view->getId()));
    $bookmark->resourceId = ID::fromString($view->getResourceId());
    $bookmark->userId = ID::fromString($view->getUserId());
    $bookmark->createdAt = $view->getCreatedAt();

    return $bookmark;
  }

  public function remove(): void {
    $this->recordThat(new BookmarkWasRemoved(
      $this->aggregateRootId(),
      DateTime::now(),
    ));
  }

  public function applyBookmarkWasCreated(BookmarkWasCreated $event): void {
    $this->resourceId = $event->resourceId;
    $this->userId = $event->userId;
    $this->createdAt = $event->createdAt;
  }

  public function getResourceId(): ID {
    return $this->resourceId;
  }

  public function getUserId(): ID {
    return $this->userId;
  }

  public function getCreatedAt(): DateTime {
    return $this->createdAt;
  }
}
