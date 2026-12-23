<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Factory;

use Slink\Image\Domain\Service\ImageAnalyzerInterface;
use Slink\Image\Domain\ValueObject\ImageMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Symfony\Component\HttpFoundation\File\File;

final readonly class ImageMetadataFactory {
  public function __construct(
    private ImageAnalyzerInterface $imageAnalyzer
  ) {
  }

  public function createFromFile(File $file, Checksum $checksum): ImageMetadata {
    $analysisData = $this->imageAnalyzer->analyze($file);

    return new ImageMetadata(
      $analysisData['size'],
      $analysisData['mimeType'],
      $analysisData['width'],
      $analysisData['height'],
      $checksum->toString()
    );
  }
}