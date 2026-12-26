<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchReassignMedia\Operation;

use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Media\Domain\Media;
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

  public function supports(BatchReassignMediaCommand $command, string $mediaId): bool {
    return $command->getTagIdsForImage($mediaId) !== null;
  }

  public function apply(Media $media, BatchReassignMediaCommand $command, string $mediaId, ID $userId): void {
    $tagIds = $command->getTagIdsForImage($mediaId);
    if ($tagIds === null) {
      return;
    }

    $validTagIds = array_reduce($tagIds, function (array $carry, string $tagId): array {
      try {
        $tag = $this->tagRepository->get(ID::fromString($tagId));
        if ($this->access->isGranted(TagAccess::Use, $tag)) {
          $carry[] = ID::fromString($tagId);
        }
      } catch (\Throwable) {
      }

      return $carry;
    }, []);

    $newTags = TagSet::create($validTagIds);
    $media->reassignTags($newTags, $userId);
  }
}
