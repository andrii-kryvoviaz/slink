<?php

declare(strict_types=1);

namespace Slink\Tag\Application\Query\GetTags;

use Doctrine\ORM\NonUniqueResultException;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Exception\TagAccessDeniedException;
use Slink\Tag\Domain\Repository\TagRepositoryInterface;

final readonly class GetTagsHandler implements QueryHandlerInterface {
  public function __construct(
    private TagRepositoryInterface   $tagRepository,
    private MediaRepositoryInterface $mediaRepository,
  ) {
  }

  /**
   * @throws NonUniqueResultException
   * @throws NotFoundException
   */
  public function __invoke(GetTagsQuery $query, string $userId): Collection {
    $mediaId = ID::fromString($query->getMediaId());

    $media = $this->mediaRepository->oneById($mediaId->toString());
    $ownerUuid = $media->getUser()?->getUuid();

    $ownerId = $ownerUuid ? ID::fromString($ownerUuid) : null;
    $currentUserId = ID::fromString($userId);

    if (!$ownerId || !$ownerId->equals($currentUserId)) {
      throw new TagAccessDeniedException();
    }

    $tags = $this->tagRepository->findByMediaId($mediaId);
    $items = array_map(fn($tag) => Item::fromEntity($tag), $tags);

    return new Collection(
      1,
      count($tags),
      count($tags),
      $items
    );
  }
}