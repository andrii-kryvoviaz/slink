<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

enum Area: string {
  case Files = 'images';
  case Cache = 'cache';
}
