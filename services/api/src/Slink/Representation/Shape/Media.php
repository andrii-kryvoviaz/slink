<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Collection\Domain\Service\CollectionScopedImageUrlBuilderInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\Resizable;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Image\Domain\Service\PublicImageUrlBuilderInterface;
use Slink\Media\Domain\Service\MediaInspectorInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\ShapeTag;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Application\Security\Viewer;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Slink\User\Domain\ValueObject\GuestUser;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

#[AutoconfigureTag(ShapeTag::Resource->value)]
final readonly class Media implements ShapeInterface {
  public function __construct(
    private MediaRepositoryInterface $images,
    private BookmarkRepositoryInterface $bookmarks,
    private ContentRepositoryInterface $items,
    private VisibilityInterface $visibility,
    private PublicImageUrlBuilderInterface $publicUrls,
    private CollectionScopedImageUrlBuilderInterface $scopedUrls,
    private NormalizerInterface $normalizer,
    private MediaInspectorInterface $inspector,
  ) {
  }

  public function shapes(array $ids, Options $options): array {
    if ($ids === []) {
      return [];
    }

    $views = array_values(array_filter(
      $this->images->findByIds($ids),
      static fn (MediaView $view): bool => $view->getUser()?->isDeleted() !== true,
    ));

    if ($views === []) {
      return [];
    }

    $imageIds = array_map(static fn (MediaView $image): string => $image->getUuid(), $views);
    $publicIds = array_flip($this->visibility->among($imageIds));
    $bookmarkCounts = $this->bookmarks->countByResourceIds($imageIds);
    $bookmarked = $this->bookmarkedIds($options->viewerUserId, $imageIds);
    $collections = $this->items->getCollectionsByImageIds($this->ownedIds($views, $options->viewerUserId));

    $shapes = [];

    foreach ($views as $image) {
      $id = $image->getUuid();
      $isPublic = isset($publicIds[$id]);
      $isOwner = $this->isOwner($image, $options->viewerUserId);
      $detailed = $options->detailed && $isOwner;
      $collectionId = $options->collectionId;

      if ($detailed) {
        $collectionId = null;
      }

      $resource = $image->getResource();
      $metadata = $image->getMetadata();

      $shape = [
        'id' => $id,
        'type' => $resource->getType()->value,
        'owner' => $this->owner($image->getOwner()),
        'isPublic' => $isPublic,
        'views' => $resource->getViews(),
        'createdAt' => $this->normalizer->normalize($resource->getCreatedAt()),
        'updatedAt' => $this->normalizer->normalize($image->getAttributes()->getUpdatedAt()),
        'bookmarkCount' => $bookmarkCounts[$id] ?? 0,
        'description' => $image->getDescription(),
        'media' => [
          'url' => $this->url($image, $isPublic && $options->explore, $isOwner, $collectionId),
          'fileName' => $image->getFileName(),
          'alt' => $image->getAttributes()->getAlt(),
          'mimeType' => $image->getMimeType(),
          ...$metadata?->getKind()->facts() ?? [],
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

      if ($detailed) {
        $shape = [...$shape, ...$this->details($image)];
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
   * @param list<MediaView> $views
   * @return list<string>
   */
  private function ownedIds(array $views, ?string $viewerUserId): array {
    $owned = array_filter($views, fn (MediaView $image): bool => $this->isOwner($image, $viewerUserId));

    return array_values(array_map(static fn (MediaView $image): string => $image->getUuid(), $owned));
  }

  private function isOwner(MediaView $image, ?string $viewerUserId): bool {
    return Viewer::fromIdentifier($viewerUserId)->owns($image);
  }

  /**
   * @return array{supportsResize: bool, supportsFormatConversion: bool, isAnimated: bool, src: string}
   */
  private function details(MediaView $image): array {
    $src = '/api/media/' . $image->getFileName();
    $format = ImageFormat::ofMime($image->getMimeType());

    if ($format === null) {
      return ['supportsResize' => false, 'supportsFormatConversion' => false, 'isAnimated' => false, 'src' => $src];
    }

    return [
      'supportsResize' => $format->is(Resizable::class),
      'supportsFormatConversion' => $format->is(Resizable::class),
      'isAnimated' => $this->inspector->isAnimated($image->key(), $format),
      'src' => $src,
    ];
  }

  private function url(MediaView $image, bool $opensPublic, bool $isOwner, ?string $collectionId): ?string {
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

      return "/api/media/{$id}.{$extension}";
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
  private function tags(MediaView $image): array {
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
   * @return array<string, mixed>
   */
  private function normalized(object $value): array {
    $normalized = $this->normalizer->normalize($value, context: ['groups' => ['public']]);

    return is_array($normalized) ? $normalized : [];
  }
}
