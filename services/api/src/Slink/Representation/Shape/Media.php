<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

use Slink\Bookmark\Domain\Repository\BookmarkRepositoryInterface;
use Slink\Collection\Domain\Service\CollectionScopedUrlBuilderInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\Resizable;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\Service\PublicUrlBuilderInterface;
use Slink\Media\Domain\Service\MediaInspectorInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\ShapeTag;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Slink\User\Domain\ValueObject\GuestUser;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

#[AutoconfigureTag(ShapeTag::Resource->value)]
final readonly class Media implements ShapeInterface {
  public function __construct(
    private MediaRepositoryInterface $mediaRepository,
    private BookmarkRepositoryInterface $bookmarks,
    private ContentRepositoryInterface $items,
    private PublicUrlBuilderInterface $publicUrls,
    private CollectionScopedUrlBuilderInterface $scopedUrls,
    private NormalizerInterface $normalizer,
    private MediaInspectorInterface $inspector,
  ) {
  }

  public function shapes(array $ids, array $publicIds, Audience $audience, Options $options = new Options()): array {
    if ($ids === []) {
      return [];
    }

    $views = array_values(array_filter(
      $this->mediaRepository->findByIds($ids),
      static fn (MediaView $view): bool => $view->getUser()?->isDeleted() !== true,
    ));

    if ($views === []) {
      return [];
    }

    $mediaIds = array_map(static fn (MediaView $media): string => $media->getUuid(), $views);
    $public = array_flip($publicIds);
    $bookmarkCounts = $this->bookmarks->countByResourceIds($mediaIds);
    $bookmarked = $this->bookmarkedIds($audience->viewerId, $mediaIds);
    $collections = $this->items->getCollectionsByMediaIds($this->ownedIds($views, $audience));

    $shapes = [];

    foreach ($views as $media) {
      $id = $media->getUuid();
      $isPublic = isset($public[$id]);
      $isOwner = $media->isOwnedBy($audience->viewerId);
      $detailed = $options->detailed && $isOwner;
      $collectionId = $options->collectionId;

      if ($detailed) {
        $collectionId = null;
      }

      $resource = $media->getResource();
      $metadata = $media->getMetadata();

      $shape = [
        'id' => $id,
        'type' => $resource->getType()->value,
        'owner' => $this->owner($media->getOwner()),
        'isPublic' => $isPublic,
        'views' => $resource->getViews(),
        'createdAt' => $this->normalizer->normalize($resource->getCreatedAt()),
        'updatedAt' => $this->normalizer->normalize($media->getAttributes()->getUpdatedAt()),
        'bookmarkCount' => $bookmarkCounts[$id] ?? 0,
        'description' => $media->getDescription(),
        'media' => [
          'url' => $this->url($media, $isPublic && $audience->opensPublic, $isOwner, $collectionId),
          'fileName' => $media->getFileName(),
          'alt' => $media->getAttributes()->getAlt(),
          'mimeType' => $media->getMimeType(),
          ...$metadata?->getKind()->facts() ?? [],
          'size' => $metadata?->getSize(),
          'license' => ($media->getLicense() ?? License::AllRightsReserved)->toArray(),
        ],
      ];

      if ($bookmarked !== null) {
        $shape['isBookmarked'] = isset($bookmarked[$id]);
      }

      if ($isOwner) {
        $shape['collections'] = $this->collectionsOf($collections[$id] ?? []);
      }

      if ($options->withTags) {
        $shape['tags'] = $isOwner ? $this->tags($media) : [];
      }

      if ($detailed) {
        $shape = [...$shape, ...$this->details($media)];
      }

      $shapes[$id] = $shape;
    }

    return $shapes;
  }

  /**
   * @param list<string> $mediaIds
   * @return array<string, int>|null
   */
  private function bookmarkedIds(?ID $viewerId, array $mediaIds): ?array {
    if ($viewerId === null) {
      return null;
    }

    return array_flip($this->bookmarks->getBookmarkedResourceIds($viewerId->toString(), $mediaIds));
  }

  /**
   * @param list<MediaView> $views
   * @return list<string>
   */
  private function ownedIds(array $views, Audience $audience): array {
    $owned = array_filter($views, static fn (MediaView $media): bool => $media->isOwnedBy($audience->viewerId));

    return array_values(array_map(static fn (MediaView $media): string => $media->getUuid(), $owned));
  }

  /**
   * @return array{supportsResize: bool, supportsFormatConversion: bool, isAnimated: bool, src: string}
   */
  private function details(MediaView $media): array {
    $src = '/api/media/' . $media->getFileName();
    $format = ImageFormat::ofMime($media->getMimeType());

    if ($format === null) {
      return ['supportsResize' => false, 'supportsFormatConversion' => false, 'isAnimated' => false, 'src' => $src];
    }

    return [
      'supportsResize' => $format->is(Resizable::class),
      'supportsFormatConversion' => $format->is(Resizable::class),
      'isAnimated' => $this->inspector->isAnimated($media->key(), $format),
      'src' => $src,
    ];
  }

  private function url(MediaView $media, bool $opensPublic, bool $isOwner, ?string $collectionId): ?string {
    $id = $media->getUuid();
    $fileName = $media->getFileName();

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
  private function tags(MediaView $media): array {
    return array_values(array_map(
      fn (TagView $tag): array => $this->normalized($tag),
      $media->getTags()->toArray(),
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
