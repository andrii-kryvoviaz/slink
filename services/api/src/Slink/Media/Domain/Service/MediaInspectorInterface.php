<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Service;

use Slink\Shared\Domain\FileSystem\Storage\Key;

interface MediaInspectorInterface {
  public function supportsResize(string $mimeType): bool;

  public function supportsFormatConversion(string $mimeType): bool;

  public function isAnimated(Key $key, string $mimeType): bool;
}
