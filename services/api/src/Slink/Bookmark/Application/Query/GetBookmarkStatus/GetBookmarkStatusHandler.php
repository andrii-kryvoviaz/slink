<?php

declare(strict_types=1);

namespace Slink\Bookmark\Application\Query\GetBookmarkStatus;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Image\Application\Service\ImageVisibilityResolver;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Application\Security\Viewer;
use Slink\Shared\Infrastructure\Exception\NotFoundException;

final readonly class GetBookmarkStatusHandler implements QueryHandlerInterface {
  public function __construct(
    private BookmarkRepositoryInterface $bookmarkRepository,
    private ImageRepositoryInterface    $imageRepository,
    private ImageVisibilityResolver     $visibilityResolver,
  ) {
  }

  /**
   * @return array{isBookmarked: bool, bookmarkCount: int}
   * @throws NotFoundException
   */
  public function __invoke(GetBookmarkStatusQuery $query, string $userId): array {
    $image = $this->imageRepository->oneById($query->imageId);

    if (!$this->visibilityResolver->allows($image, Viewer::fromIdentifier($userId))) {
      throw new NotFoundException();
    }

    $status = $this->bookmarkRepository->getBookmarkStatus($query->imageId, $userId);

    return $status->toPayload();
  }
}
