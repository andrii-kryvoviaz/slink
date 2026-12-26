<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetMediaList;

use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\Cursor;
use Slink\Shared\Domain\ValueObject\CursorPaginatorResult;
use Slink\Shared\Domain\ValueObject\SortCursor;
use Slink\Shared\Infrastructure\Pagination\CursorPaginator;
use Slink\Tag\Domain\Service\TagFilterServiceInterface;

final readonly class GetMediaListHandler implements QueryHandlerInterface {
  public function __construct(
    private ImageRepositoryInterface  $repository,
    private TagFilterServiceInterface $tagFilterService,
    private Processor                 $processor,
    private CursorPaginator           $cursorPaginator,
  ) {
  }

  public function __invoke(GetMediaListQuery $query, string $userId, bool $includeTags = false): Collection {
    $list = $query->getQuery();
    $tagFilterData = $this->tagFilterService->createTagFilterData(
      $list->getTagIds(),
      $list->requireAllTags(),
      $userId,
    );

    $filter = new ImageListFilter(
      limit: $list->getLimit(),
      orderBy: $list->getOrderBy(),
      order: $list->getOrder(),
      userId: $userId,
      searchTerm: $list->getSearchTerm(),
      searchBy: $list->getSearchBy(),
      cursor: $list->getCursor(),
      tagFilterData: $tagFilterData,
    );

    $paginator = $this->cursorPaginator->paginate(
      iterator_to_array($this->repository->geImageList($filter), preserve_keys: false),
      $list->getLimit(),
    );

    $images = [];

    if ($paginator !== null) {
      $images = iterator_to_array($paginator->items, preserve_keys: false);
    }

    $ids = array_map(static fn (MediaView $image): string => $image->getUuid(), $images);
    $shapes = $this->processor->resources($ids, new Options(viewerUserId: $userId, withTags: $includeTags));

    return new Collection(
      page: null,
      limit: $list->getLimit(),
      total: $this->repository->countImageList($filter),
      data: array_map(static fn (string $id): Item => Item::fromPayload('Media', $shapes[$id]), $ids),
      nextCursor: $this->nextCursor($list->getOrderBy(), $paginator, $images),
    );
  }

  /**
   * @param list<MediaView> $images
   */
  private function nextCursor(string $orderBy, ?CursorPaginatorResult $paginator, array $images): ?string {
    if ($paginator?->nextCursor === null) {
      return null;
    }

    if ($orderBy === 'attributes.createdAt') {
      return (string) $paginator->nextCursor;
    }

    $last = end($images);

    if (!$last instanceof MediaView) {
      return null;
    }

    return SortCursor::of($this->sortKey($orderBy, $last), $last->getUuid())->encode();
  }

  private function sortKey(string $orderBy, MediaView $image): string|int|null {
    if ($orderBy === 'attributes.views') {
      return $image->getResource()->getViews();
    }

    if ($orderBy === 'attributes.fileName') {
      return $image->getFileName();
    }

    $updatedAt = $image->getAttributes()->getUpdatedAt();

    if ($updatedAt === null) {
      return null;
    }

    return Cursor::fromEntityData($updatedAt, $image->getUuid())->timestamp;
  }
}
