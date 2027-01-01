<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Store;

use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IFileInfo;
use Icewind\SMB\IShare;
use Slink\Shared\Domain\Exception\NotFoundException as StorageNotFoundException;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\FileSystem\Smb\Reader;
use Symfony\Component\HttpFoundation\File\File;

final class SmbStore extends AbstractStore {
  public function __construct(
    private readonly IShare $share,
    string $root,
    private readonly ?Reader $reader = null,
  ) {
    parent::__construct($root);
  }

  public function put(Key $key, File $file): void {
    $this->ensure();

    $this->share->put($file->getPathname(), $this->resolve($key));
  }

  public function write(Key $key, string $content): void {
    $this->ensure();

    $stream = $this->share->write($this->resolve($key));

    try {
      fwrite($stream, $content);
    } finally {
      fclose($stream);
    }
  }

  public function read(Key $key): ?string {
    $path = $this->resolve($key);

    if (!$this->exists($path)) {
      return null;
    }

    try {
      $content = stream_get_contents($this->share->read($path));
    } catch (NotFoundException) {
      return null;
    }

    if ($content === false) {
      return null;
    }

    return $content;
  }

  public function stream(Key $key): FileStream {
    $path = $this->resolve($key);

    try {
      $info = $this->share->stat($path);
      $size = $info->getSize();

      $version = $this->version($info->getMTime(), $size);
      $reopen = null;
      $reader = $this->reader;

      if ($reader !== null) {
        $reopen = static fn (int $offset, int $length): mixed => $reader->slice($path, $offset, $length);
      }

      return new FileStream($this->share->read($path), $size, $reopen, version: $version);
    } catch (NotFoundException) {
      throw new StorageNotFoundException();
    }
  }

  public function has(Key $key): bool {
    return $this->exists($this->resolve($key));
  }

  public function delete(Key $key): void {
    $this->remove($this->resolve($key));
  }

  public function purge(Key $key): void {
    $prefix = $key->prefix();

    foreach ($this->files() as $info) {
      if (str_starts_with($info->getName(), $prefix)) {
        $this->remove($info->getPath());
      }
    }
  }

  public function clear(): int {
    $count = 0;

    foreach ($this->files() as $info) {
      try {
        $this->share->del($info->getPath());
        $count++;
      } catch (NotFoundException) {
      }
    }

    return $count;
  }

  /**
   * @return list<IFileInfo>
   */
  private function files(): array {
    $files = [];

    try {
      foreach ($this->share->dir($this->root) as $info) {
        if ($info->isDirectory()) {
          continue;
        }

        $files[] = $info;
      }
    } catch (NotFoundException) {
    }

    return $files;
  }

  private function remove(string $path): void {
    try {
      $this->share->del($path);
    } catch (NotFoundException) {
    }
  }

  private function exists(string $path): bool {
    try {
      $this->share->stat($path);

      return true;
    } catch (NotFoundException) {
      return false;
    }
  }

  private function ensure(): void {
    $path = '';

    foreach (explode('/', $this->root) as $segment) {
      $path .= $segment . '/';

      if (!$this->exists($path)) {
        $this->share->mkdir($path);
      }
    }
  }
}
