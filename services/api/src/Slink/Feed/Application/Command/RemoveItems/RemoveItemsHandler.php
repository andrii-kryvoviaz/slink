<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\RemoveItems;

use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class RemoveItemsHandler implements CommandHandlerInterface {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private ResourceRepositoryInterface $resources,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(RemoveItemsCommand $command, string $userId): Outcome {
    if ($command->getResourceIds() === []) {
      throw new InvalidArgumentException('Select at least one image.', 'resourceIds');
    }

    $root = $this->feeds->oneById($command->getFeedId())->rootFeed();
    $resourceIds = array_values(array_unique($command->getResourceIds()));

    if (!$this->access->isGranted(FeedAccess::Remove, new FeedAccessContext($root))) {
      throw new FeedAccessDeniedException();
    }

    $this->resources->preload($resourceIds);
    $held = $this->items->findByResources($root->getUuid(), $resourceIds);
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
