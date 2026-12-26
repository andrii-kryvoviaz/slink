<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetPublicImageById;

use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Representation\Context\ImageContext;
use Slink\Representation\Processor\ImageProcessor;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;

final readonly class GetPublicImageByIdHandler implements QueryHandlerInterface {
  public function __construct(
    private ImageRepositoryInterface $repository,
    private ImageProcessor   $resourceProcessor,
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

    if (!$imageView->getAttributes()->isPublic()) {
      throw new NotFoundException();
    }

    $representationContext ??= new ImageContext();

    return $this->resourceProcessor->one($imageView, $representationContext);
  }
}
