<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetPublicImageById;

use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Representation\Context\ImageContext;
use Slink\Representation\Processor\ImageProcessor;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class GetPublicImageByIdHandler implements QueryHandlerInterface {
  public function __construct(
    private ImageRepositoryInterface $repository,
    private ImageProcessor   $resourceProcessor,
    private VisibilityInterface $visibility,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(
    GetPublicImageByIdQuery $query,
    ?ImageContext   $representationContext = null,
  ): Item {
    $imageView = $this->repository->oneById($query->getId());

    if (!$this->visibility->isPublic(ID::fromString($query->getId()))) {
      throw new NotFoundException();
    }

    $representationContext ??= new ImageContext();

    return $this->resourceProcessor->one($imageView, $representationContext);
  }
}
