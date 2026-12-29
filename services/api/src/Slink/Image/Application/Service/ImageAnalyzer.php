<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\File\File;

#[AsTaggedItem(ImageFormat::class)]
final readonly class ImageAnalyzer implements MediaAnalyzerInterface {
  public function analyze(File $file, Checksum $checksum): MediaMetadata {
    [$width, $height] = getimagesize($file->getPathname()) ?: [0, 0];

    return new MediaMetadata(
      $file->getSize(),
      $file->getMimeType() ?? throw new UnsupportedMediaTypeException(null),
      new Image($width, $height),
      $checksum->toString(),
    );
  }
}
