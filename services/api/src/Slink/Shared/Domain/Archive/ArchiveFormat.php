<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Archive;

enum ArchiveFormat {
  case Zip;

  public function mimeType(): string {
    return match ($this) {
      self::Zip => 'application/zip',
    };
  }

  public function extension(): string {
    return match ($this) {
      self::Zip => 'zip',
    };
  }
}
