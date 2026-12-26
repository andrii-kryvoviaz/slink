<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\AddItems;

use Slink\Feed\Application\Service\Outcome;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class AddItemsHandler implements CommandHandlerInterface {
  private const float SPACING = 0.000001;

  public function __construct(
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private ResourceRepositoryInterface $resources,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(AddItemsCommand $command, string $userId): Outcome {
    if ($command->getResourceIds() === []) {
      throw new InvalidArgumentException('Select at least one image.', 'resourceIds');
    }

    $root = $this->feeds->oneById($command->getFeedId())->rootFeed();
    $resourceIds = array_values(array_unique($command->getResourceIds()));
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
    $base = (float) $addedAt->format('U.u');

    foreach (array_values($missing) as $index => $resource) {
      $this->items->add(Item::ofResource(
        ID::ordered()->toString(),
        $root,
        $resource,
        $resource->getUser(),
        $base + $index * self::SPACING,
        $addedAt,
      ));
    }

    return Outcome::of($resourceIds, array_keys($found));
  }
}
