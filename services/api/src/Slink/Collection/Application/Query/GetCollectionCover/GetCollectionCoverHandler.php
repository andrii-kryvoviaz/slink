<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollectionCover;

use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetCollectionCoverHandler implements QueryHandlerInterface {
  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private ContentRepositoryInterface $items,
    private CollectionCoverGeneratorInterface $coverGenerator,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(GetCollectionCoverQuery $query, ?string $userId = null): string {
    $collection = $this->collectionRepository->findById($query->getId());

    if ($collection === null || !$this->access->isGranted(ResourceAccess::View, $collection->resource())) {
      throw new NotFoundException();
    }

    $mediaIds = $this->items->getFirstMediaIdsByCollectionIds([$query->getId()], 5);
    $collectionMediaIds = $mediaIds[$query->getId()] ?? [];

    if (empty($collectionMediaIds)) {
      throw new NotFoundException();
    }

    $content = $this->coverGenerator->getCoverContent($query->getId(), $collectionMediaIds);

    if ($content === null) {
      throw new NotFoundException();
    }

    return $content;
  }
}
