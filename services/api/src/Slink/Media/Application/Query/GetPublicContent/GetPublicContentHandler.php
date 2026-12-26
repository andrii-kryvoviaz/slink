<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetPublicContent;

use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class GetPublicContentHandler implements QueryHandlerInterface {
  public function __construct(
    private MediaRepositoryInterface $repository,
    private MediaContentLoader $loader,
    private VisibilityInterface $visibility,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(GetPublicContentQuery $query): Item {
    $media = $this->repository->oneById($query->mediaId);

    if (!$this->visibility->isPublic(ID::fromString($query->mediaId))) {
      throw new NotFoundException();
    }

    $payload = $this->loader->load(
      $media,
      $query->rendition->format(),
      $query->rendition->transforms(),
    );

    return Item::fromContent($payload->content, $payload->mimeType, CachePolicy::revocable());
  }
}
