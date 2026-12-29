<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetMediaList;

use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Media\Domain\Filter\MediaListFilter;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Pagination\CursorPaginator;
use Slink\Tag\Domain\Service\TagFilterServiceInterface;

final readonly class GetMediaListHandler implements QueryHandlerInterface {
  public function __construct(
    private MediaRepositoryInterface  $repository,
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

    $filter = new MediaListFilter(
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
      iterator_to_array($this->repository->findByFilter($filter), preserve_keys: false),
      $query->getLimit(),
    );

    $views = [];
    $nextCursor = null;

    if ($paginator !== null) {
      $views = iterator_to_array($paginator->items, preserve_keys: false);
    }

    $last = array_last($views);

    if ($last !== null && $paginator?->nextCursor !== null) {
      $nextCursor = $query->getOrderBy()->cursor($last)->encode();
    }

    $ids = array_map(static fn (MediaView $media): string => $media->getUuid(), $views);
    $audience = Audience::member(ID::fromString($userId));
    $shapes = $this->processor->resources($ids, $audience, new Options(withTags: $includeTags));
    $items = [];

    foreach ($ids as $id) {
      if (isset($shapes[$id])) {
        $items[] = Item::fromPayload('Media', $shapes[$id]);
      }
    }

    return new Collection(
      page: null,
      limit: $query->getLimit(),
      total: $this->repository->countByFilter($filter),
      data: $items,
      nextCursor: $nextCursor,
    );
  }
}
