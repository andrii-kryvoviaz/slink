<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\Service;

use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Domain\ValueObject\Card;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Image->value)]
#[AsTaggedItem(ResourceType::Video->value)]
final readonly class MediaResourceAdapter implements ResourceAdapterInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
  ) {}

  public function resourceClass(): string {
    return Media::class;
  }

  public function load(ID $id): HasResource {
    return $this->mediaStore->get($id);
  }

  public function resolve(array $ids): array {
    if ($ids === []) {
      return [];
    }

    $cards = [];
    foreach ($this->mediaStore->getByIds($ids)->toArray() as $id => $media) {
      $file = $media->previewFile();
      $attributes = $media->getAttributes();
      $facts = $media->getMetadata()->getKind()->facts();
      $cards[$id] = new Card(
        title: $attributes->getFileName(),
        cover: '/media/' . $file,
        link: '/info/' . $id,
        preview: $file,
        format: strtolower($attributes->getExtension()),
        width: $facts['width'] ?? null,
        height: $facts['height'] ?? null,
        poster: $facts['poster'] ?? null,
      );
    }

    return $cards;
  }
}
