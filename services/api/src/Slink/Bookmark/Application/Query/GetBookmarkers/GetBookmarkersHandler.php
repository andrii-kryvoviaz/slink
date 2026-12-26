<?php

declare(strict_types=1);

namespace Slink\Bookmark\Application\Query\GetBookmarkers;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\CursorPaginatorResult;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Pagination\CursorPaginationTrait;
use Slink\Shared\Infrastructure\Pagination\CursorPaginator;

final readonly class GetBookmarkersHandler implements QueryHandlerInterface {
  use CursorPaginationTrait;

  public function __construct(
    private BookmarkRepositoryInterface $bookmarkRepository,
    private ResourceRepositoryInterface $resourceRepository,
    private CursorPaginator             $cursorPaginator,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(GetBookmarkersQuery $query, string $userId): Collection {
    $resource = $this->resourceRepository->findById($query->resourceId);

    if ($resource === null) {
      throw new NotFoundException();
    }

    if (!$resource->isOwnedBy(ID::fromString($userId))) {
      throw new ForbiddenException('You can only view bookmarkers for your own images');
    }

    $bookmarks = $this->bookmarkRepository->findByResourceId(
      $query->resourceId,
      $query->getLimit(),
      $query->getCursor(),
    );

    $total = $this->bookmarkRepository->countByResourceId($query->resourceId);

    $paginator = $this->cursorPaginator->paginate($bookmarks->getIterator(), $query->getLimit());

    $items = iterator_map(
      $paginator->items ?? [],
      fn(BookmarkView $bookmark) => Item::fromEntity($bookmark, groups: ['bookmarkers'])
    );

    return Collection::fromCursorPaginator(
      $paginator === null ? null : new CursorPaginatorResult($items, $paginator->nextCursor, $paginator->previousCursor),
      limit: $query->getLimit(),
      total: $total
    );
  }
}
