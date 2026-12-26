<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Collection\Domain\Service\CollectionScopedImageUrlBuilderInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Image\Domain\Enum\License;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Service\PublicImageUrlBuilderInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\ShapeTag;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Application\Security\Viewer;
use Slink\Shared\Domain\ValueObject\Cursor;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Slink\User\Domain\ValueObject\GuestUser;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

#[AutoconfigureTag(ShapeTag::Resource->value)]
final readonly class Image implements ShapeInterface {
  public function __construct(
    private ImageRepositoryInterface $images,
    private BookmarkRepositoryInterface $bookmarks,
    private ItemRepositoryInterface $items,
    private VisibilityInterface $visibility,
    private PublicImageUrlBuilderInterface $publicUrls,
    private CollectionScopedImageUrlBuilderInterface $scopedUrls,
    private NormalizerInterface $normalizer,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function shapes(array $ids, Options $options): array {
    if ($ids === []) {
      return [];
    }

    $views = iterator_to_array($this->images->geImageList(new ImageListFilter(
      limit: count($ids),
      uuids: $ids,
    )), preserve_keys: false);

    if ($views === []) {
      return [];
    }

    $imageIds = array_map(static fn (ImageView $image): string => $image->getUuid(), $views);
    $publicIds = array_flip($this->visibility->among($imageIds));
    $bookmarkCounts = $this->bookmarks->countByResourceIds($imageIds);
    $bookmarked = $this->bookmarkedIds($options->viewerUserId, $imageIds);
    $collections = $this->items->getCollectionsByImageIds($this->ownedIds($views, $options->viewerUserId));

    $opensPublic = $options->collectionId === null || $this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED);

    $shapes = [];

    foreach ($views as $image) {
      $id = $image->getUuid();
      $isPublic = isset($publicIds[$id]);
      $isOwner = $this->isOwner($image, $options->viewerUserId);
      $resource = $image->getResource();
      $metadata = $image->getMetadata();

      $shape = [
        'id' => $id,
        'type' => ResourceType::Image->value,
        'owner' => $this->owner($image->getOwner()),
        'isPublic' => $isPublic,
        'views' => $resource->getViews(),
        'createdAt' => $this->date($resource->getCreatedAt(), $id),
        'updatedAt' => $this->date($image->getAttributes()->getUpdatedAt(), $id),
        'bookmarkCount' => $bookmarkCounts[$id] ?? 0,
        'description' => $image->getDescription(),
        'media' => [
          'url' => $this->url($image, $isPublic && $opensPublic, $isOwner, $options->collectionId),
          'fileName' => $image->getFileName(),
          'alt' => $image->getAttributes()->getAlt(),
          'mimeType' => $image->getMimeType(),
          'width' => $metadata?->getWidth(),
          'height' => $metadata?->getHeight(),
          'size' => $metadata?->getSize(),
          'license' => ($image->getLicense() ?? License::AllRightsReserved)->toArray(),
        ],
      ];

      if ($bookmarked !== null) {
        $shape['isBookmarked'] = isset($bookmarked[$id]);
      }

      if ($isOwner) {
        $shape['collections'] = $this->collectionsOf($collections[$id] ?? []);
      }

      if ($options->withTags) {
        $shape['tags'] = $isOwner ? $this->tags($image) : [];
      }

      $shapes[$id] = $shape;
    }

    return $shapes;
  }

  /**
   * @param list<string> $imageIds
   * @return array<string, int>|null
   */
  private function bookmarkedIds(?string $viewerUserId, array $imageIds): ?array {
    if ($viewerUserId === null) {
      return null;
    }

    return array_flip($this->bookmarks->getBookmarkedResourceIds($viewerUserId, $imageIds));
  }

  /**
   * @param list<ImageView> $views
   * @return list<string>
   */
  private function ownedIds(array $views, ?string $viewerUserId): array {
    $owned = array_filter($views, fn (ImageView $image): bool => $this->isOwner($image, $viewerUserId));

    return array_values(array_map(static fn (ImageView $image): string => $image->getUuid(), $owned));
  }

  private function isOwner(ImageView $image, ?string $viewerUserId): bool {
    return Viewer::fromIdentifier($viewerUserId)->owns($image);
  }

  private function url(ImageView $image, bool $opensPublic, bool $isOwner, ?string $collectionId): ?string {
    $id = $image->getUuid();
    $fileName = $image->getFileName();

    if ($opensPublic) {
      return $this->publicUrls->build($id, $fileName);
    }

    if ($collectionId !== null) {
      return $this->scopedUrls->build($id, $fileName, $collectionId);
    }

    if ($isOwner) {
      $extension = pathinfo($fileName, PATHINFO_EXTENSION);

      return "/image/{$id}.{$extension}";
    }

    return null;
  }

  /**
   * @param array<CollectionView> $collections
   * @return list<array{id: string, name: string}>
   */
  private function collectionsOf(array $collections): array {
    return array_values(array_map(
      static fn (CollectionView $collection): array => ['id' => $collection->getUuid(), 'name' => $collection->getName()],
      $collections,
    ));
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function tags(ImageView $image): array {
    return array_values(array_map(
      fn (TagView $tag): array => $this->normalized($tag),
      $image->getTags()->toArray(),
    ));
  }

  /**
   * @return array<string, mixed>
   */
  private function owner(UserView|GuestUser $owner): array {
    return $this->normalized($owner);
  }

  /**
   * @return array<string, mixed>|null
   */
  private function date(?DateTime $date, string $id): ?array {
    if ($date === null) {
      return null;
    }

    return [
      'formattedDate' => Cursor::fromEntityData($date, $id)->timestamp,
      'timestamp' => $date->getUnixTimeStamp(),
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function normalized(object $value): array {
    $normalized = $this->normalizer->normalize($value, context: ['groups' => ['public']]);

    return is_array($normalized) ? $normalized : [];
  }
}
