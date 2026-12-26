<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Factory;

use Slink\Image\Domain\Service\ImageAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Symfony\Component\HttpFoundation\File\File;

final readonly class ImageMetadataFactory {
  public function __construct(
    private ImageAnalyzerInterface $imageAnalyzer
  ) {
  }

  public function createFromFile(File $file, Checksum $checksum): MediaMetadata {
    $analysisData = $this->imageAnalyzer->analyze($file);

    return new MediaMetadata(
      $analysisData['size'],
      $analysisData['mimeType'],
      new Image($analysisData['width'], $analysisData['height']),
      $checksum->toString()
    );
  }
}