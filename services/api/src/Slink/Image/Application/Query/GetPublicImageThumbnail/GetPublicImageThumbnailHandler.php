<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetPublicImageThumbnail;

use Slink\Image\Application\Service\ImageContentLoader;
use Slink\Image\Domain\Enum\ImageFormat;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class GetPublicImageThumbnailHandler implements QueryHandlerInterface {
  public function __construct(
    private ImageRepositoryInterface $repository,
    private ImageContentLoader $loader,
    private VisibilityInterface $visibility,
    #[Autowire('%image.thumbnail_size%')]
    private int $size,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(GetPublicImageThumbnailQuery $query): Item {
    $imageView = $this->repository->oneById($query->imageId);

    if (!$this->visibility->isPublic(ID::fromString($query->imageId))) {
      throw new NotFoundException();
    }

    $payload = $this->loader->load(
      $imageView,
      ImageFormat::WEBP->value,
      [
        'width' => $this->size,
        'height' => $this->size,
        'crop' => true,
      ],
    );

    return Item::fromContent($payload->content, $payload->mimeType, CachePolicy::revocable());
  }
}
