<?php

declare(strict_types=1);

namespace Slink\Representation\Provider;

use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Representation\Context\BookmarkContext;
use Slink\Representation\Context\ImageContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ProviderInterface;
use Slink\Representation\Processor\ImageProcessor;
use Slink\Representation\ProviderTag;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(ProviderTag::Bookmark->value)]
final readonly class BookmarkedImageProvider implements ProviderInterface {
  public function __construct(
    private ImageRepositoryInterface $imageRepository,
    private ImageProcessor   $imageProcessor,
  ) {
  }

  public function getProviderKey(): string {
    return 'images';
  }

  public function supports(ContextInterface $context): bool {
    if (!$context instanceof BookmarkContext) {
      return false;
    }

    return $context->imageIds !== [];
  }

  /**
   * @param BookmarkContext $context
   * @return array<string, array<string, mixed>>
   */
  public function fetch(ContextInterface $context): array {
    $images = $this->imageRepository->geImageList(new ImageListFilter(
      limit: count($context->imageIds),
      isPublic: true,
      uuids: $context->imageIds,
    ));

    $items = $this->imageProcessor->many($images, new ImageContext(
      groups: ['public', 'bookmark', 'license', 'tag'],
      viewerUserId: $context->viewerUserId,
    ));

    $result = [];

    foreach ($items as $item) {
      if (!is_array($item->resource)) {
        continue;
      }

      $result[$item->resource['id']] = $item->resource;
    }

    return $result;
  }
}
