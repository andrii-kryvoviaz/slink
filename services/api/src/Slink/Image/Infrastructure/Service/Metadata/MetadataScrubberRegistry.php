<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service\Metadata;

use Slink\Media\Domain\Format\ImageFormat;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class MetadataScrubberRegistry {
  /** @var array<string, MetadataScrubber> */
  private array $_scrubbers;

  /**
   * @param iterable<MetadataScrubber> $scrubbers
   */
  public function __construct(
    #[AutowireIterator('image.metadata_scrubber')]
    iterable $scrubbers
  ) {
    $map = [];
    foreach ($scrubbers as $scrubber) {
      $map[$scrubber->format()->value] = $scrubber;
    }

    $this->_scrubbers = $map;
  }

  public function scrubberFor(ImageFormat $format): ?MetadataScrubber {
    return $this->_scrubbers[$format->value] ?? null;
  }
}
