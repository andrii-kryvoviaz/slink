<?php

declare(strict_types=1);

namespace Slink\Representation\Provider;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Collection\Domain\Service\CollectionScopedImageUrlBuilderInterface;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Service\PublicImageUrlBuilderInterface;
use Slink\Representation\Context\ItemContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ItemProviderInterface;
use Slink\Representation\ProviderTag;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[AutoconfigureTag(ProviderTag::CollectionItem->value)]
final readonly class CollectionScopedImageUrlProvider implements ItemProviderInterface {
  public function __construct(
    private ImageRepositoryInterface $imageRepository,
    private CollectionScopedImageUrlBuilderInterface $scopedUrls,
    private PublicImageUrlBuilderInterface $publicUrls,
    private VisibilityInterface $visibility,
    private AuthorizationCheckerInterface $access,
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

    $publicIds = array_flip($this->publicAmong($imageIds));
    $result = [];

    foreach ($images as $image) {
      $id = $image->getUuid();

      if (isset($publicIds[$id])) {
        $result[$id] = $this->publicUrls->build($id, $image->getFileName());
        continue;
      }

      $result[$id] = $this->scopedUrls->build($id, $image->getFileName(), $collectionId);
    }

    return $result;
  }

  /**
   * @param array<string> $imageIds
   * @return list<string>
   */
  private function publicAmong(array $imageIds): array {
    if (!$this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED)) {
      return [];
    }

    return $this->visibility->among(array_values($imageIds));
  }
}
