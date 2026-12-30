<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Image;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\File\File;

#[AsTaggedItem(ImageFormat::class)]
final readonly class ImageAnalyzer implements MediaAnalyzerInterface {
  public function __construct(
    private ImageInspectorInterface $inspector,
  ) {
  }

  public function analyze(File $file, Format $format): Image {
    return Image::of($format, $this->inspector->dimensions($file->getPathname()));
  }
}
