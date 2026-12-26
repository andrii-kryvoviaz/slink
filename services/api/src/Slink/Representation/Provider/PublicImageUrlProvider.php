<?php

declare(strict_types=1);

namespace Slink\Representation\Provider;

use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Service\PublicImageUrlBuilderInterface;
use Slink\Representation\Context\ImageContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ImageProviderInterface;
use Slink\Representation\ProviderTag;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(ProviderTag::Image->value)]
final readonly class PublicImageUrlProvider implements ImageProviderInterface {
  public function __construct(
    private ImageRepositoryInterface $imageRepository,
    private PublicImageUrlBuilderInterface $urlBuilder,
  ) {
  }

  public function getProviderKey(): string {
    return 'urls';
  }

  public function supports(ContextInterface $context): bool {
    if (!$context instanceof ImageContext) {
      return false;
    }

    if (!$context->hasGroup('public')) {
      return false;
    }

    return $context->imageIds !== [];
  }

  /**
   * @param ImageContext $context
   * @return array<string, string>
   */
  public function fetch(ContextInterface $context): array {
    $imageIds = $context->imageIds;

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
      );
    }

    return $result;
  }
}
