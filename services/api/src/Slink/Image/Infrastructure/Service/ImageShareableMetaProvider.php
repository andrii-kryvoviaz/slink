<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service;

use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Share\Domain\Enum\ShareableType;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;

final readonly class ImageShareableMetaProvider implements ShareableMetaProviderInterface {
  public function __construct(
    private ImageRepositoryInterface $imageRepository,
    private ImageResourceAdapter $adapter,
  ) {}

  public function supports(): ShareableType {
    return ShareableType::Image;
  }

  public function guestGate(): string {
    return GuestAccessVoter::GUEST_MEDIA_SHARE_ALLOWED;
  }

  public function grants(): ResourceAccess {
    return ResourceAccess::Original;
  }

  public function resolve(array $ids): array {
    if ($ids === []) {
      return [];
    }

    $meta = [];
    foreach ($this->imageRepository->findByIds($ids) as $image) {
      $card = $this->adapter->card($image);
      $metadata = $image->getMetadata();
      $entry = [
        'id' => $image->getUuid(),
        'name' => $card['title'],
        'previewUrl' => $card['cover'],
        'format' => strtolower($image->getAttributes()->getExtension()),
      ];

      if ($metadata !== null) {
        $entry['width'] = $metadata->getWidth();
        $entry['height'] = $metadata->getHeight();
      }

      $meta[$image->getUuid()] = $entry;
    }

    return $meta;
  }
}
