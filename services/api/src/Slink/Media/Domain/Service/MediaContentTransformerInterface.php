<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Service;

use Slink\Media\Domain\ValueObject\MediaContent;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Share\Domain\ValueObject\Variant;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface MediaContentTransformerInterface {
  public function transform(MediaView $media, Variant $variant): ?MediaContent;
}
