<?php

declare(strict_types=1);

namespace Slink\Representation\Provider;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Collection\Domain\Service\CollectionScopedImageUrlBuilderInterface;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Representation\Context\ItemContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ItemProviderInterface;
use Slink\Representation\ProviderTag;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(ProviderTag::CollectionItem->value)]
final readonly class CollectionScopedImageUrlProvider implements ItemProviderInterface {
  public function __construct(
    private ImageRepositoryInterface $imageRepository,
    private CollectionScopedImageUrlBuilderInterface $urlBuilder,
  ) {
  }

  public function getProviderKey(): string {
    return 'urls';
  }

  public function supportsItemType(ResourceType $type): bool {
    return $type === ResourceType::Image;
  }

  public function supports(ContextInterface $context): bool {
    if (!$context instanceof ItemContext) {
      return false;
    }

    if ($context->getScopedCollectionId() === null) {
      return false;
    }

    return $context->hasItemsOfType(ResourceType::Image);
  }

  /**
   * @param ItemContext $context
   * @return array<string, string>
   */
  public function fetch(ContextInterface $context): array {
    $collectionId = $context->getScopedCollectionId();

    if ($collectionId === null) {
      return [];
    }

    $imageIds = $context->getItemIdsByType(ResourceType::Image);

    if (empty($imageIds)) {
      return [];
    }

    $images = $this->imageRepository->geImageList(new ImageListFilter(
      limit: count($imageIds),
      uuids: $imageIds,
    ));

    $result = [];

    foreach ($images as $image) {
      $result[$image->getUuid()] = $this->urlBuilder->build(
        $image->getUuid(),
        $image->getFileName(),
        $collectionId,
      );
    }

    return $result;
  }
}
