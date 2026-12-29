<?php

declare(strict_types=1);

namespace Slink\Bookmark\Application\Query\GetBookmarkStatus;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetBookmarkStatusHandler implements QueryHandlerInterface {
  public function __construct(
    private BookmarkRepositoryInterface   $bookmarkRepository,
    private ResourceRepositoryInterface   $resourceRepository,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @return array{isBookmarked: bool, bookmarkCount: int}
   * @throws NotFoundException
   */
  public function __invoke(GetBookmarkStatusQuery $query, string $userId): array {
    $resource = $this->resourceRepository->findById($query->resourceId);

    if ($resource === null || !$this->access->isGranted(ResourceAccess::Detail, $resource->toResource())) {
      throw new NotFoundException();
    }

    $status = $this->bookmarkRepository->getBookmarkStatus($query->resourceId, $userId);

    return $status->toPayload();
  }
}
