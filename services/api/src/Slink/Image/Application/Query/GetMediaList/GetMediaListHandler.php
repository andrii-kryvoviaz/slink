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
    $tagFilterData = $this->tagFilterService->createTagFilterData(
      $query->getTagIds(),
      $query->requireAllTags(),
      $userId,
    );

    $filter = new ImageListFilter(
      limit: $query->getLimit(),
      orderBy: $query->getOrderBy(),
      order: $query->getOrder(),
      userId: $userId,
      searchTerm: $query->getSearchTerm(),
      searchBy: $query->getSearchBy(),
      cursor: $query->getCursor(),
      tagFilterData: $tagFilterData,
    );

    $paginator = $this->cursorPaginator->paginate(
      iterator_to_array($this->repository->geImageList($filter), preserve_keys: false),
      $query->getLimit(),
    );

    $images = [];
    $nextCursor = null;

    if ($paginator !== null) {
      $images = iterator_to_array($paginator->items, preserve_keys: false);
    }

    $last = array_last($images);

    if ($last !== null && $paginator?->nextCursor !== null) {
      $nextCursor = $query->getOrderBy()->cursor($last)->encode();
    }

    $ids = array_map(static fn (MediaView $image): string => $image->getUuid(), $images);
    $shapes = $this->processor->resources($ids, new Options(viewerUserId: $userId, withTags: $includeTags));

    return new Collection(
      page: null,
      limit: $query->getLimit(),
      total: $this->repository->countImageList($filter),
      data: array_map(static fn (string $id): Item => Item::fromPayload('Media', $shapes[$id]), $ids),
      nextCursor: $nextCursor,
    );
  }
}
