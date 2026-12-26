<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia\Operation;

use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Media\Domain\ValueObject\TagSet;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Enum\TagAccess;
use Slink\Tag\Domain\Repository\TagStoreRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[AutoconfigureTag('batch_reassign.operation')]
final class ReassignTagsOperation implements BatchReassignOperationInterface {
  public function __construct(
    private readonly TagStoreRepositoryInterface $tagRepository,
    private readonly AuthorizationCheckerInterface $access,
  ) {}

  public function apply(BatchReassignMediaCommand $command, array $media, ID $userId): void {
    $usable = [];

    foreach ($media as $mediaId => $item) {
      $tagIds = $command->getTagIdsForImage($mediaId);

      if ($tagIds === null) {
        continue;
      }

      foreach ($tagIds as $tagId) {
        $usable[$tagId] ??= $this->isUsable($tagId);
      }

      $allowed = array_filter($tagIds, static fn (string $tagId): bool => $usable[$tagId]);
      $item->reassignTags(TagSet::create(array_map(ID::fromString(...), $allowed)), $userId);
    }
  }

  private function isUsable(string $tagId): bool {
    try {
      return $this->access->isGranted(TagAccess::Use, $this->tagRepository->get(ID::fromString($tagId)));
    } catch (\Throwable) {
      return false;
    }
  }
}
