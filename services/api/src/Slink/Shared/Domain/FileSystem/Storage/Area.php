<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

enum Area: string {
  case Images = 'images';
  case Cache = 'cache';
}
