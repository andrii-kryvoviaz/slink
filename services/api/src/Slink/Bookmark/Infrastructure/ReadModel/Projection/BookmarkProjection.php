<?php

declare(strict_types=1);

namespace Slink\Bookmark\Infrastructure\ReadModel\Projection;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Bookmark\Domain\Event\BookmarkWasCreated;
use Slink\Bookmark\Domain\Event\BookmarkWasRemoved;
use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractProjection;
use Slink\User\Infrastructure\ReadModel\View\UserView;

final class BookmarkProjection extends AbstractProjection {
  public function __construct(
    private readonly BookmarkRepositoryInterface $bookmarkRepository,
    private readonly EntityManagerInterface $em,
  ) {
  }

  public function handleBookmarkWasCreated(BookmarkWasCreated $event): void {
    /** @var UserView $user */
    $user = $this->em->getReference(UserView::class, $event->userId->toString());
    /** @var ResourceView $resource */
    $resource = $this->em->getReference(ResourceView::class, $event->resourceId->toString());

    $bookmark = new BookmarkView(
      $event->id->toString(),
      $user,
      $resource,
      $event->createdAt,
    );

    $this->bookmarkRepository->add($bookmark);
  }

  public function handleBookmarkWasRemoved(BookmarkWasRemoved $event): void {
    $bookmark = $this->bookmarkRepository->findById($event->id->toString());

    if ($bookmark === null) {
      return;
    }

    $this->bookmarkRepository->remove($bookmark);
  }
}
