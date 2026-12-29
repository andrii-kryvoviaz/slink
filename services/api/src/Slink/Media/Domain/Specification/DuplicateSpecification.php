<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Specification;

use Slink\Media\Domain\Exception\DuplicateMediaException;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class DuplicateSpecification implements DuplicateSpecificationInterface {
  public function __construct(
    private MediaRepositoryInterface       $mediaRepository,
    private ConfigurationProviderInterface $configurationProvider
  ) {
  }

  /**
   * @throws DuplicateMediaException
   */
  public function ensureNoDuplicate(MediaMetadata $metadata, ?ID $userId = null): void {
    $sha1Hash = $metadata->getSha1Hash();
    $deduplicationEnabled = $this->configurationProvider->get('media.enableDeduplication') ?? true;

    if (!$sha1Hash || !$deduplicationEnabled) {
      return;
    }

    $existing = $this->mediaRepository->findBySha1Hash($sha1Hash, $userId);

    if ($existing !== null) {
      throw new DuplicateMediaException($existing);
    }
  }
}
