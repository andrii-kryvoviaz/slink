<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

interface RenamableInterface {
  public function rename(string $from, string $to): void;
}
