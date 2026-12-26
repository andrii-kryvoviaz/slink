<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetPublicImageContent;

use Slink\Image\Application\Service\ImageContentLoader;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class GetPublicImageContentHandler implements QueryHandlerInterface {
  public function __construct(
    private ImageRepositoryInterface $repository,
    private ImageContentLoader $loader,
    #[Autowire('%image.public_max_width%')]
    private int $maxWidth,
    private VisibilityInterface $visibility,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(GetPublicImageContentQuery $query): Item {
    $imageView = $this->repository->oneById($query->imageId);

    if (!$this->visibility->isPublic(ID::fromString($query->imageId))) {
      throw new NotFoundException();
    }

    $payload = $this->loader->load(
      $imageView,
      transforms: [
        'width' => $this->maxWidth,
      ],
    );

    return Item::fromContent($payload->content, $payload->mimeType, CachePolicy::revocable());
  }
}
