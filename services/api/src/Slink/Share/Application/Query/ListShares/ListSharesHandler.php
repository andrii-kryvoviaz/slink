<?php

declare(strict_types=1);

namespace Slink\Share\Application\Query\ListShares;

use Slink\Representation\Share;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Share\Domain\Filter\ShareListFilter;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Service\ShareServiceInterface;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Infrastructure\Pagination\CursorPaginator;

final readonly class ListSharesHandler implements QueryHandlerInterface {
  public function __construct(
    private ShareRepositoryInterface $shareRepository,
    private ShareServiceInterface $shareService,
    private ResourceAdapterLocator $adapters,
    private CursorPaginator $cursorPaginator,
  ) {}

  public function __invoke(ListSharesQuery $query, string $userId, ?string $shareableId = null): Collection {
    $filter = new ShareListFilter(
      limit: $query->getLimit(),
      orderBy: $query->getOrderBy(),
      order: $query->getOrder(),
      cursor: $query->getCursor(),
      searchTerm: $query->getSearchTerm(),
      expiry: $query->getExpiry(),
      protection: $query->getProtection(),
      type: $query->getType(),
      shareableId: $shareableId,
      userId: $userId,
    );

    /** @var list<ShareView> $shares */
    $shares = iterator_to_array($this->shareRepository->getShareList($filter));
    $total = $this->shareRepository->countShareList($filter);

    $cards = $this->adapters->resolve(array_map(static fn(ShareView $share): ResourceView => $share->getResource(), $shares));

    $items = array_map(
      fn(ShareView $share): Item => Item::fromEntity(
        new Share(
          view: $share,
          url: $this->shareService->resolveUrl($share),
          card: $cards[$share->getResourceId()] ?? null,
        ),
        extra: ['id' => $share->getId()],
      ),
      $shares,
    );

    $paginated = $this->cursorPaginator->paginate($items, $query->getLimit());

    return Collection::fromCursorPaginator($paginated, limit: $query->getLimit(), total: $total);
  }
}
