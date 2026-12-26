<?php

declare(strict_types=1);

namespace Slink\Bookmark\Application\Query\GetBookmarkStatus;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetBookmarkStatusHandler implements QueryHandlerInterface {
  public function __construct(
    private BookmarkRepositoryInterface   $bookmarkRepository,
    private ImageRepositoryInterface      $imageRepository,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @return array{isBookmarked: bool, bookmarkCount: int}
   * @throws NotFoundException
   */
  public function __invoke(GetBookmarkStatusQuery $query, string $userId): array {
    $image = $this->imageRepository->oneById($query->imageId);

    if (!$this->access->isGranted(ResourceAccess::Detail, $image->resource())) {
      throw new NotFoundException();
    }

    $status = $this->bookmarkRepository->getBookmarkStatus($query->imageId, $userId);

    return $status->toPayload();
  }
}
