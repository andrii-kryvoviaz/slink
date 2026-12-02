<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollectionArchive;

use Slink\Collection\Domain\Enum\CollectionAccess;
use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetCollectionArchiveHandler implements QueryHandlerInterface {
  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private CollectionItemRepositoryInterface $collectionItemRepository,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(GetCollectionArchiveQuery $query): ?CollectionArchive {
    $collection = $this->collectionRepository->findById($query->getId());

    if ($collection === null) {
      return null;
    }

    if (!$this->access->isGranted(CollectionAccess::View, $collection)) {
      return null;
    }

    $files = [];
    foreach ($this->collectionItemRepository->getOwnedImageFileNames($query->getId()) as $file) {
      $files[] = $file;
    }
    if ($files === []) {
      return null;
    }

    return new CollectionArchive($collection->getName(), $files);
  }
}
