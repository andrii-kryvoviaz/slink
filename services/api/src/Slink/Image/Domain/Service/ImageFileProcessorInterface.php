<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Service;

use Slink\Media\Domain\Format\ImageFormat;
use Slink\Shared\Domain\FileSystem\Checksum;

interface ImageFileProcessorInterface {
  public function convertFormatFile(
    string $sourcePath,
    string $targetPath,
    ImageFormat $format,
    ?int $quality = null,
    bool $strip = true
  ): void;

  public function stripMetadata(string $path): Checksum;
}
