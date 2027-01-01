<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

enum Area: string {
  case Media = 'media';
  case Cache = 'cache';
  case Chunks = 'chunks';

  public function path(): string {
    return 'slink/' . $this->value;
  }
}
