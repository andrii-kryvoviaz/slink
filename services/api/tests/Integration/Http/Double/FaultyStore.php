<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Symfony\Component\HttpFoundation\File\File;

final readonly class FaultyStore implements StoreInterface {
  public function __construct(private StoreInterface $inner) {
  }

  public function put(Key $key, File $file): void {
    $this->interfere($key);
    $this->inner->put($key, $file);
  }

  public function write(Key $key, string $content): void {
    $this->interfere($key);
    $this->inner->write($key, $content);
  }

  public function read(Key $key): ?string {
    return $this->inner->read($key);
  }

  public function stream(Key $key): FileStream {
    return $this->inner->stream($key);
  }

  public function source(Key $key): FileSource {
    return $this->inner->source($key);
  }

  public function has(Key $key): bool {
    return $this->inner->has($key);
  }

  public function delete(Key $key): void {
    $this->inner->delete($key);
  }

  public function purge(Key $key): void {
    $this->inner->purge($key);
  }

  public function clear(): int {
    return $this->inner->clear();
  }

  private function interfere(Key $key): void {
    if (!\str_ends_with($key->toString(), '.webp')) {
      return;
    }

    $meanwhile = FaultyStorage::$meanwhile;
    FaultyStorage::$meanwhile = null;

    if ($meanwhile !== null) {
      $meanwhile();
    }

    if (FaultyStorage::$failures > 0) {
      FaultyStorage::$failures--;

      throw new \RuntimeException('The storage is not reachable.');
    }
  }
}
