<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\AddItems;

use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class AddItemsHandler implements CommandHandlerInterface {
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
  public function __invoke(AddItemsCommand $command): Outcome {
    $feed = $this->feeds->oneById($command->getFeedId());
    $ids = $command->getResourceIds();
    $resources = $this->resources->findByIds($ids);

    foreach ($ids as $id) {
      if (!$this->access->isGranted(FeedAccess::Add, FeedAccessContext::of($feed, $resources[$id] ?? null))) {
        throw new FeedAccessDeniedException();
      }
    }

    $held = $this->items->findByResources($feed->rootFeed()->getUuid(), $ids);

    foreach (array_diff_key($resources, $held) as $resource) {
      $this->items->add(Item::in($feed, $resource));
    }

    return Outcome::of($ids, array_keys($resources));
  }
}
