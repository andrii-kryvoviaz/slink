<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Specification;

use Slink\Image\Domain\Exception\DuplicateImageException;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Media\Domain\Specification\DuplicateSpecificationInterface;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class ImageDuplicateSpecification implements DuplicateSpecificationInterface {
  public function __construct(
    private ImageRepositoryInterface       $imageRepository,
    private ConfigurationProviderInterface $configurationProvider
  ) {
  }

  /**
   * @throws DuplicateImageException
   */
  public function ensureNoDuplicate(MediaMetadata $metadata, ?ID $userId = null): void {
    $sha1Hash = $metadata->getSha1Hash();
    $deduplicationEnabled = $this->configurationProvider->get('media.enableDeduplication') ?? true;

    if (!$sha1Hash || !$deduplicationEnabled) {
      return;
    }

    $existingImage = $this->imageRepository->findBySha1Hash($sha1Hash, $userId);

    if ($existingImage !== null) {
      throw new DuplicateImageException($existingImage);
    }
  }
}