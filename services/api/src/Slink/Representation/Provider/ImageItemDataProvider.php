<?php

declare(strict_types=1);

namespace Slink\Representation\Provider;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Representation\Context\ItemContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ItemProviderInterface;
use Slink\Representation\ProviderTag;
use Slink\Shared\Application\Http\Item;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(ProviderTag::CollectionItem->value)]
final readonly class ImageItemDataProvider implements ItemProviderInterface {
  public function __construct(
    private ImageRepositoryInterface $imageRepository,
    private BookmarkRepositoryInterface $bookmarkRepository,
  ) {
  }

  public function getProviderKey(): string {
    return 'items';
  }

  public function supportsItemType(ResourceType $type): bool {
    return $type === ResourceType::Image;
  }

  public function supports(ContextInterface $context): bool {
    if (!$context instanceof ItemContext) {
      return false;
    }

    return $context->hasItemsOfType(ResourceType::Image);
  }

  /**
   * @param ItemContext $context
   * @return array<string, Item>
   */
  public function fetch(ContextInterface $context): array {
    $imageIds = $context->getItemIdsByType(ResourceType::Image);

    if (empty($imageIds)) {
      return [];
    }

    $images = $this->imageRepository->geImageList(new ImageListFilter(
      limit: count($imageIds),
      uuids: $imageIds
    ));
    $bookmarkCounts = $this->bookmarkRepository->countByResourceIds($imageIds);
    $result = [];

    foreach ($images as $image) {
      $result[$image->getUuid()] = Item::fromEntity($image, [
        'bookmarkCount' => $bookmarkCounts[$image->getUuid()] ?? 0,
      ]);
    }

    return $result;
  }
}
