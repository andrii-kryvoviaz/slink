<?php

declare(strict_types=1);

namespace Slink\Representation\Provider;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Bookmark\Domain\ValueObject\BookmarkStatus;
use Slink\Representation\Context\ImageContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ImageProviderInterface;
use Slink\Representation\ProviderTag;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(ProviderTag::Image->value)]
final readonly class BookmarkDataProvider implements ImageProviderInterface {
  public function __construct(
    private BookmarkRepositoryInterface $repository,
  ) {
  }

  public function getProviderKey(): string {
    return 'bookmarks';
  }

  public function supports(ContextInterface $context): bool {
    return $context->hasGroup('bookmark') && $context instanceof ImageContext;
  }

  /**
   * @param ImageContext $context
   * @return array<string, BookmarkStatus>
   */
  public function fetch(ContextInterface $context): array {
    $counts = $this->repository->countByResourceIds($context->imageIds);
    $bookmarked = array_flip($this->bookmarkedImageIds($context));
    $statuses = [];

    foreach ($context->imageIds as $imageId) {
      $statuses[$imageId] = new BookmarkStatus(
        isBookmarked: isset($bookmarked[$imageId]),
        bookmarkCount: $counts[$imageId] ?? 0,
      );
    }

    return $statuses;
  }

  /**
   * @return array<string>
   */
  private function bookmarkedImageIds(ImageContext $context): array {
    if ($context->viewerUserId === null) {
      return [];
    }

    return $this->repository->getBookmarkedResourceIds($context->viewerUserId, $context->imageIds);
  }
}
