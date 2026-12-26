<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia\Operation;

use Slink\Feed\Application\Service\Membership;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Media\Domain\Media;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[AutoconfigureTag('batch_reassign.operation')]
final class ReassignCollectionsOperation implements BatchReassignOperationInterface {
  public function __construct(
    private readonly ContentRepositoryInterface $items,
    private readonly FeedRepositoryInterface $feeds,
    private readonly Membership $membership,
    private readonly AuthorizationCheckerInterface $access,
  ) {}

  public function apply(BatchReassignMediaCommand $command, array $media, ID $userId): void {
    $current = $this->items->getCollectionIdsByImageIds(array_keys($media));
    $added = [];
    $removed = [];

    foreach (array_keys($media) as $mediaId) {
      $desiredIds = $command->getCollectionIdsForImage($mediaId);

      if ($desiredIds === null) {
        continue;
      }

      $currentIds = $current[$mediaId] ?? [];
      $added = $this->group($added, $mediaId, ...array_diff($desiredIds, $currentIds));
      $removed = $this->group($removed, $mediaId, ...array_diff($currentIds, $desiredIds));
    }

    foreach ($this->feeds->collections(array_keys($added + $removed)) as $collection) {
      $incoming = $this->allowed(FeedAccess::Add, $collection, $added[$collection->getUuid()] ?? [], $media);
      $outgoing = $this->allowed(FeedAccess::Remove, $collection, $removed[$collection->getUuid()] ?? [], $media);

      if ($incoming !== []) {
        $this->membership->add($collection, $incoming);
      }

      if ($outgoing !== []) {
        $this->membership->remove($collection, $outgoing);
      }
    }
  }

  /**
   * @param array<string, list<string>> $groups
   * @return array<string, list<string>>
   */
  private function group(array $groups, string $mediaId, string ...$collectionIds): array {
    foreach ($collectionIds as $collectionId) {
      $groups[$collectionId][] = $mediaId;
    }

    return $groups;
  }

  /**
   * @param list<string> $mediaIds
   * @param array<string, Media> $media
   * @return list<string>
   */
  private function allowed(FeedAccess $access, Feed $collection, array $mediaIds, array $media): array {
    return array_values(array_filter(
      $mediaIds,
      fn (string $mediaId): bool => $this->access->isGranted($access, new FeedAccessContext($collection, $media[$mediaId]->resource())),
    ));
  }
}
