<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\ChangeVisibility;

use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Media\Application\Batch\BatchCommandInterface;
use Slink\Media\Application\Batch\BatchOperationInterface;
use Slink\Media\Application\Batch\RefusedException;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * @implements BatchOperationInterface<ChangeVisibilityCommand>
 */
#[AsTaggedItem(index: ChangeVisibilityCommand::class)]
final readonly class ChangeVisibilityOperation implements BatchOperationInterface {
  public function __construct(
    private ResourceRepositoryInterface $resources,
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function access(): ResourceAccess {
    return ResourceAccess::Edit;
  }

  public function apply(array $media, BatchCommandInterface $command): void {
    $explore = $this->feeds->explore();
    $resources = $this->resources->findByIds(array_keys($media));
    $listed = $this->items->findByResources($explore->getUuid(), array_keys($media));

    if ($command->isPublic()) {
      $this->ensure(FeedAccess::Add, $explore, $resources);
      $this->publish($explore, array_diff_key($resources, $listed));

      return;
    }

    $this->ensure(FeedAccess::Remove, $explore, $resources);

    foreach ($listed as $item) {
      $this->items->remove($item);
    }
  }

  /**
   * @param array<string, ResourceView> $resources
   * @throws RefusedException
   */
  private function ensure(FeedAccess $right, Feed $explore, array $resources): void {
    foreach ($resources as $resource) {
      if (!$this->access->isGranted($right, FeedAccessContext::of($explore, $resource))) {
        throw new RefusedException(new FeedAccessDeniedException());
      }
    }
  }

  /**
   * @param array<string, ResourceView> $resources
   */
  private function publish(Feed $explore, array $resources): void {
    foreach ($resources as $resource) {
      $this->items->add(Item::in($explore, $resource));
    }
  }
}
