<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\UntagMedia;

use Slink\Media\Domain\Exception\UnauthorizedImageAccessException;
use Slink\Media\Domain\Exception\UnauthorizedTagAccessException;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Enum\TagAccess;
use Slink\Tag\Domain\Repository\TagStoreRepositoryInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class UntagMediaHandler implements CommandHandlerInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private TagStoreRepositoryInterface $tagStore,
    private AuthorizationCheckerInterface $access,
  ) {}

  public function __invoke(UntagMediaCommand $command, string $userId): void {
    $mediaId = ID::fromString($command->getImageId());
    $tagId = ID::fromString($command->getTagId());
    $userId = ID::fromString($userId);

    $media = $this->mediaStore->get($mediaId);

    if (!$this->access->isGranted(ResourceAccess::Tag, $media->resource())) {
      throw new UnauthorizedImageAccessException($mediaId, $userId);
    }

    $tag = $this->tagStore->get($tagId);
    if (!$this->access->isGranted(TagAccess::Use, $tag)) {
      throw new UnauthorizedTagAccessException($tagId, $userId);
    }

    $media->removeTag($tagId, $userId);

    $this->mediaStore->store($media);
  }
}
