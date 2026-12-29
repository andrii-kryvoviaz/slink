<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\ChangeCollections;

use Slink\Feed\Domain\Enum\FeedAccess;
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
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * @implements BatchOperationInterface<ChangeCollectionsCommand>
 */
#[AsTaggedItem(index: ChangeCollectionsCommand::class)]
final readonly class ChangeCollectionsOperation implements BatchOperationInterface {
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
    $contexts = $this->contexts([...$command->remove(), ...$command->add()]);
    $added = $this->allowed(FeedAccess::Add, $contexts, $command->add());

    if (array_diff($command->add(), array_keys($added)) !== []) {
      throw new RefusedException(new NotFoundException());
    }

    $removed = $this->allowed(FeedAccess::Remove, $contexts, array_diff($command->remove(), $command->add()));

    $this->change(array_keys($media), $removed, $added);
  }

  /**
   * @param list<string> $ids
   * @return array<string, FeedAccessContext>
   */
  private function contexts(array $ids): array {
    $collections = $this->resources->findByIds($ids);

    return array_map(
      static fn (Feed $feed): FeedAccessContext => FeedAccessContext::of($feed, collection: $collections[$feed->getUuid()] ?? null),
      $this->feeds->collections($ids),
    );
  }

  /**
   * @param array<string, FeedAccessContext> $contexts
   * @param array<string> $ids
   * @return array<string, Feed>
   */
  private function allowed(FeedAccess $right, array $contexts, array $ids): array {
    $allowed = array_filter(
      array_intersect_key($contexts, array_flip($ids)),
      fn (FeedAccessContext $context): bool => $this->access->isGranted($right, $context),
    );

    return array_map(static fn (FeedAccessContext $context): Feed => $context->feed, $allowed);
  }

  /**
   * @param list<string> $ids
   * @param array<string, Feed> $removed
   * @param array<string, Feed> $added
   * @throws NotFoundException
   */
  private function change(array $ids, array $removed, array $added): void {
    $held = $this->items->findInCollections($ids);
    $leaving = [];
    $joining = [];

    foreach ($ids as $id) {
      $resource = $this->resources->findById($id) ?? throw new NotFoundException();
      $current = $held[$id] ?? [];

      foreach (array_intersect_key($current, $removed) as $item) {
        $leaving[] = $item;
      }

      foreach (array_diff_key($added, $current) as $collection) {
        $joining[] = Item::in($collection, $resource);
      }
    }

    $this->items->replace($leaving, $joining);
  }
}
