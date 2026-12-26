<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollectionArchive;

use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Domain\Service\CollectionArchiveWriterInterface;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetCollectionArchiveHandler implements QueryHandlerInterface {
  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private CollectionItemRepositoryInterface $collectionItemRepository,
    private AuthorizationCheckerInterface $access,
    private CollectionArchiveWriterInterface $archiveWriter,
  ) {
  }

  public function __invoke(GetCollectionArchiveQuery $query): ?PreparedCollectionArchive {
    $collection = $this->collectionRepository->findById($query->getId());

    if ($collection === null) {
      return null;
    }

    if (!$this->access->isGranted(ResourceAccess::View, $collection->resource())) {
      return null;
    }

    $files = iterator_to_array($this->collectionItemRepository->getOwnedImageFiles($query->getId()), false);
    if ($files === []) {
      return null;
    }

    return $this->archiveWriter->prepare(new CollectionArchive($collection->getName(), $files));
  }
}
