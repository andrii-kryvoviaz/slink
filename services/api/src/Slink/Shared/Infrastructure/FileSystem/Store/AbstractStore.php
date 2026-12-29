<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Store;

use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;

abstract class AbstractStore implements StoreInterface {
  public function __construct(
    protected readonly string $root,
  ) {
  }

  #[\Override]
  public function source(Key $key): FileSource {
    return FileSource::fromStream($this->stream($key));
  }

  protected function resolve(Key $key): string {
    return $this->join($key->toString());
  }

  protected function scope(Key $key): string {
    return $this->join($key->prefix());
  }

  protected function version(int $modified, int $size): string {
    return \sprintf('%x-%x', $modified, $size);
  }

  private function join(string $name): string {
    if ($this->root === '') {
      return $name;
    }

    return $this->root . '/' . $name;
  }
}
