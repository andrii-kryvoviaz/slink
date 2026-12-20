<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Symfony\Component\HttpFoundation\File\File;

interface StoreInterface {
  public function put(Key $key, File $file): void;

  public function write(Key $key, string $content): void;

  public function read(Key $key): ?string;

  public function stream(Key $key): FileStream;

  public function source(Key $key): FileSource;

  public function has(Key $key): bool;

  public function delete(Key $key): void;

  public function purge(Key $key): void;

  public function clear(): int;
}
