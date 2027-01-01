<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Store;

use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Exception\Storage\LocalStorageException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

final class LocalStore extends AbstractStore {
  public function put(Key $key, File $file): void {
    $this->ensure();

    $file->move($this->root, $key->toString());
  }

  public function write(Key $key, string $content): void {
    $this->ensure();

    new Filesystem()->dumpFile($this->resolve($key), $content);
  }

  public function read(Key $key): ?string {
    $path = $this->resolve($key);

    if (!is_file($path)) {
      return null;
    }

    try {
      $content = file_get_contents($path);

      if ($content === false) {
        return null;
      }

      return $content;
    } catch (\Exception) {
      throw new NotFoundException();
    }
  }

  public function stream(Key $key): FileStream {
    $path = $this->resolve($key);

    if (!is_file($path)) {
      throw new NotFoundException();
    }

    $resource = fopen($path, 'rb');

    if ($resource === false) {
      throw new NotFoundException();
    }

    $stat = fstat($resource) ?: throw new NotFoundException();

    return new FileStream($resource, $stat['size'], path: $path, version: $this->version($stat['mtime'], $stat['size']));
  }

  #[\Override]
  public function source(Key $key): FileSource {
    $path = $this->resolve($key);

    if (!is_file($path)) {
      throw new NotFoundException();
    }

    return FileSource::fromLocalPath($path);
  }

  public function has(Key $key): bool {
    return file_exists($this->resolve($key));
  }

  public function delete(Key $key): void {
    new Filesystem()->remove($this->resolve($key));
  }

  public function purge(Key $key): void {
    $files = glob($this->scope($key) . '*');

    if ($files === false) {
      return;
    }

    new Filesystem()->remove(array_filter($files, is_file(...)));
  }

  public function clear(): int {
    if (!is_dir($this->root)) {
      return 0;
    }

    $files = glob($this->root . '/*');

    if ($files === false) {
      return 0;
    }

    $count = 0;

    foreach ($files as $file) {
      if (is_file($file)) {
        unlink($file);
        $count++;
      }
    }

    return $count;
  }

  private function ensure(): void {
    if (is_dir($this->root)) {
      return;
    }

    if (!@mkdir($this->root, 0755, true) && !is_dir($this->root)) {
      throw LocalStorageException::unableToCreateDirectory($this->root);
    }
  }
}
