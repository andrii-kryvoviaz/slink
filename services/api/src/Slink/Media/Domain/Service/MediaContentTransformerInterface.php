<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Service;

use Slink\Media\Domain\ValueObject\MediaContent;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface MediaContentTransformerInterface {
  /**
   * @param array<string, mixed> $transforms
   */
  public function transform(MediaView $media, ?string $format, array $transforms): ?MediaContent;
}
