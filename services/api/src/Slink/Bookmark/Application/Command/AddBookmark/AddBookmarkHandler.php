<?php

declare(strict_types=1);

namespace Slink\Bookmark\Application\Command\AddBookmark;

use Slink\Bookmark\Domain\Bookmark;
use Slink\Bookmark\Domain\Context\BookmarkCreationContext;
use Slink\Bookmark\Domain\Repository\BookmarkStoreRepositoryInterface;
use Slink\Bookmark\Domain\Specification\PublicImageBookmarkSpecification;
use Slink\Bookmark\Domain\Specification\SelfBookmarkSpecification;
use Slink\Resource\Application\Guard\Capability;
use Slink\Resource\Domain\Bookmarkable;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class AddBookmarkHandler implements CommandHandlerInterface {
  public function __construct(
    private BookmarkStoreRepositoryInterface $bookmarkStore,
    private ResourceRepositoryInterface $resourceRepository,
    private VisibilityInterface $visibility,
    private Capability $capability,
  ) {
  }

  public function __invoke(AddBookmarkCommand $command, string $userId): ID {
    $this->capability->ensure($command->resourceId, Bookmarkable::class);

    $bookmarkId = ID::generate();
    $resourceId = ID::fromString($command->resourceId);
    $userId = ID::fromString($userId);

    $context = new BookmarkCreationContext(
      new SelfBookmarkSpecification($this->resourceRepository),
      new PublicImageBookmarkSpecification($this->visibility),
    );

    $bookmark = Bookmark::create(
      $bookmarkId,
      $resourceId,
      $userId,
      $context,
    );

    $this->bookmarkStore->store($bookmark);

    return $bookmarkId;
  }
}
