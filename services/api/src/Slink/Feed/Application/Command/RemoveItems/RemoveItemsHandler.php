<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\RemoveItems;

use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class RemoveItemsHandler implements CommandHandlerInterface {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private ResourceRepositoryInterface $resources,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @throws FeedAccessDeniedException
   * @throws NotFoundException
   */
  public function __invoke(RemoveItemsCommand $command): Outcome {
    $feed = $this->feeds->oneById($command->getFeedId());

    if (!$this->access->isGranted(FeedAccess::Remove, FeedAccessContext::of($feed))) {
      throw new FeedAccessDeniedException();
    }

    $ids = $command->getResourceIds();
    $removable = array_filter(
      $this->resources->findByIds($ids),
      fn (ResourceView $resource): bool => $this->access->isGranted(FeedAccess::Remove, FeedAccessContext::of($feed, $resource)),
    );
    $held = array_filter(
      $this->items->findByResources($feed->rootFeed()->getUuid(), $ids),
      static fn (Item $item): bool => $item->isIn($feed),
    );

    if (array_diff_key($held, $removable) !== []) {
      throw new FeedAccessDeniedException();
    }

    foreach ($held as $item) {
      $this->items->remove($item);
    }

    return Outcome::of($ids, array_keys($removable));
  }
}
