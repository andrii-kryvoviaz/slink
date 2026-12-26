<?php

declare(strict_types=1);

namespace Slink\Bookmark\Application\Query\GetUserBookmarks;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Infrastructure\Pagination\CursorPaginator;

final readonly class GetUserBookmarksHandler implements QueryHandlerInterface {
  public function __construct(
    private BookmarkRepositoryInterface $repository,
    private Processor                   $processor,
    private CursorPaginator             $cursorPaginator,
  ) {
  }

  /**
   * @throws \Exception
   */
  public function __invoke(GetUserBookmarksQuery $query, string $userId): Collection {
    $bookmarks = iterator_to_array($this->repository->findByUserId(
      $userId,
      $query->getLimit(),
      $query->getCursor(),
    ), preserve_keys: false);

    $total = $this->repository->countByUserId($userId);

    $shapes = $this->processor->resources(
      array_map(static fn(BookmarkView $bookmark): string => $bookmark->getResourceId(), $bookmarks),
      new Options(viewerUserId: $userId, withTags: true),
    );

    $items = array_map(
      fn(BookmarkView $bookmark): Item => Item::fromEntity($bookmark, ['resource' => $this->resource($bookmark, $shapes)]),
      $bookmarks,
    );
    $paginator = $this->cursorPaginator->paginate($items, $query->getLimit());

    return Collection::fromCursorPaginator(
      $paginator,
      limit: $query->getLimit(),
      total: $total
    );
  }

  /**
   * @param array<string, array<string, mixed>> $shapes
   * @return array<string, mixed>
   */
  private function resource(BookmarkView $bookmark, array $shapes): array {
    $shape = $shapes[$bookmark->getResourceId()] ?? null;

    if ($shape === null || $shape['isPublic'] !== true) {
      return ['id' => $bookmark->getResourceId(), 'type' => $bookmark->getResource()->getType()->value];
    }

    return $shape;
  }
}
