<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Command\ReorderCollectionItems;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class ReorderCollectionItemsHandler implements CommandHandlerInterface {
  public function __construct(
    private CollectionRepositoryInterface $collections,
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(ReorderCollectionItemsCommand $command, string $userId): void {
    $feed = $this->feeds->oneById($command->getCollectionId());

    if (!$this->access->isGranted(FeedAccess::Arrange, new FeedAccessContext($feed))) {
      throw new CollectionAccessDeniedException();
    }

    $itemsByResource = $this->items->findByResources($feed->getUuid(), array_values($command->getOrderedItemIds()));
    $listed = array_filter(array_map(
      static fn (string $itemId): ?Item => $itemsByResource[$itemId] ?? null,
      $command->getOrderedItemIds(),
    ));
    $placed = [];

    foreach ([...$listed, ...$this->items->getInPositionOrder($feed->getUuid())] as $item) {
      if (isset($placed[$item->getResourceId()])) {
        continue;
      }

      $placed[$item->getResourceId()] = true;
      $item->moveTo((float) count($placed));
    }

    $this->collections->oneById($feed->getUuid())->touch();
  }
}
