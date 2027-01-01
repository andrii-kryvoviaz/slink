<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Service;

use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\ValueObject\MediaContent;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface MediaContentTransformerInterface {
  /**
   * @param array<int|string, mixed> $query
   * @return array<string, int|bool|string>
   *
   * @throws InvalidArgumentException
   */
  public function parameters(array $query): array;

  /**
   * @param array<int|string, mixed> $query
   *
   * @throws InvalidArgumentException
   */
  public function variant(Format $format, ?string $extension, array $query): Variant;

  public function transform(MediaView $media, Variant $variant): ?MediaContent;
}
