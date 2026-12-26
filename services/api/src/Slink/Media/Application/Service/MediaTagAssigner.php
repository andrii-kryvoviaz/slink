<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service;

use Slink\Media\Domain\Exception\UnauthorizedTagAccessException;
use Slink\Media\Domain\Media;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Repository\TagRepositoryInterface;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;

final readonly class MediaTagAssigner {
  public function __construct(
    private TagRepositoryInterface $tagRepository,
  ) {
  }

  /**
   * @param array<string> $tagIds
   */
  public function assign(Media $media, array $tagIds, ?ID $userId): void {
    if ($userId === null || $tagIds === []) {
      return;
    }

    $ownedIds = array_map(
      static fn(TagView $tag) => $tag->getUuid(),
      $this->tagRepository->findExactTagsByIds($tagIds, $userId),
    );

    foreach ($tagIds as $tagId) {
      if (!in_array($tagId, $ownedIds, true)) {
        throw new UnauthorizedTagAccessException(ID::fromString($tagId), $userId);
      }

      $media->tagWith(ID::fromString($tagId), $userId);
    }
  }
}
