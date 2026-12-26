<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollectionItems;

use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Representation\Context\ItemContext;
use Slink\Representation\Processor\ItemProcessor;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Infrastructure\Pagination\CursorPaginator;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetCollectionItemsHandler implements QueryHandlerInterface {
  public function __construct(
    private ItemRepositoryInterface $items,
    private ItemProcessor $resourceProcessor,
    private CursorPaginator $cursorPaginator,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(GetCollectionItemsQuery $query, ?string $userId = null): Collection {
    $audience = new Audience($userId, $this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED));
    $paginator = $this->items->getCollectionItemsByCursor(
      $query->getCollectionId(),
      $query->getLimit(),
      $query->getCursor(),
      $audience,
    );

    $items = iterator_to_array($paginator);
    $total = $this->items->countCollectionItems($query->getCollectionId(), $audience);

    $context = (new ItemContext())->withItems($items);

    if ($query->isScoped()) {
      $context = $context->withScopedCollection($query->getCollectionId());
    }

    $processedItems = $this->resourceProcessor->many($items, $context);
    $cursorResult = $this->cursorPaginator->paginate($processedItems, $query->getLimit());

    return Collection::fromCursorPaginator(
      $cursorResult,
      limit: $query->getLimit(),
      total: $total
    );
  }
}
