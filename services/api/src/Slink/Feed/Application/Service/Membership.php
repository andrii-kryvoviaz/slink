<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Service;

use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Feed\Domain\ValueObject\Position;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class Membership {
  private const float SPACING = 0.000001;

  public function __construct(
    private ItemRepositoryInterface $items,
    private ResourceRepositoryInterface $resources,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @param list<string> $resourceIds
   * @throws FeedAccessDeniedException
   */
  public function add(Feed $feed, array $resourceIds): Outcome {
    $root = $feed->rootFeed();
    $resourceIds = array_values(array_unique($resourceIds));
    $this->resources->preload($resourceIds);
    $found = [];

    foreach ($resourceIds as $resourceId) {
      $resource = $this->resources->findById($resourceId);

      if (!$this->access->isGranted(FeedAccess::Add, new FeedAccessContext($root, $resource?->toResource()))) {
        throw new FeedAccessDeniedException();
      }

      if ($resource !== null) {
        $found[$resourceId] = $resource;
      }
    }

    $missing = array_diff_key($found, $this->items->findByResources($root->getUuid(), $resourceIds));
    $addedAt = DateTime::now();

    foreach (array_values($missing) as $index => $resource) {
      $this->items->add(Item::ofResource(
        ID::ordered()->toString(),
        $feed,
        $resource,
        $resource->getUser(),
        Position::at($addedAt, $index * self::SPACING),
        $addedAt,
      ));
    }

    return Outcome::of($resourceIds, array_keys($found));
  }

  /**
   * @param list<string> $resourceIds
   * @throws FeedAccessDeniedException
   */
  public function remove(Feed $feed, array $resourceIds): Outcome {
    $root = $feed->rootFeed();
    $resourceIds = array_values(array_unique($resourceIds));

    if (!$this->access->isGranted(FeedAccess::Remove, new FeedAccessContext($root))) {
      throw new FeedAccessDeniedException();
    }

    $this->resources->preload($resourceIds);
    $held = array_filter(
      $this->items->findByResources($root->getUuid(), $resourceIds),
      static fn (Item $item): bool => $item->isIn($feed),
    );
    $processed = [];

    foreach ($resourceIds as $resourceId) {
      $resource = $this->resources->findById($resourceId);

      if ($resource === null) {
        continue;
      }

      if ($this->access->isGranted(FeedAccess::Remove, new FeedAccessContext($root, $resource->toResource()))) {
        $processed[] = $resourceId;
        continue;
      }

      if (isset($held[$resourceId])) {
        throw new FeedAccessDeniedException();
      }
    }

    foreach ($held as $item) {
      $this->items->remove($item);
    }

    return Outcome::of($resourceIds, $processed);
  }
}
