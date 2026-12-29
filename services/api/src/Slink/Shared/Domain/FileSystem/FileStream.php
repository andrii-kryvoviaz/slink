<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem;

use Closure;
use RuntimeException;

final class FileStream {
  private const int CHUNK_SIZE = 8192;

  private int $origin = 0;

  /**
   * @param resource $resource
   * @param (Closure(int, int): resource)|null $reopen
   */
  public function __construct(
    private mixed $resource,
    private readonly int $size,
    private readonly ?Closure $reopen = null,
    private readonly ?string $path = null,
    private readonly ?string $version = null,
  ) {
  }

  public static function fromString(string $content): self {
    $resource = \fopen('php://memory', 'w+b');

    if ($resource === false) {
      throw new RuntimeException('Unable to open an in-memory stream');
    }

    \fwrite($resource, $content);
    \rewind($resource);

    return new self($resource, \strlen($content));
  }

  /**
   * @return resource
   */
  public function resource(): mixed {
    return $this->resource;
  }

  public function size(): int {
    return $this->size;
  }

  public function path(): ?string {
    return $this->path;
  }

  public function version(): ?string {
    return $this->version;
  }

  public function seek(int $offset, int $length): void {
    $this->moveTo($offset, $length);
  }

  /**
   * @param resource $output
   */
  public function copyTo(mixed $output, int $offset, int $length): int {
    if ($length <= 0) {
      return 0;
    }

    $this->moveTo($offset, $length);

    return (int) \stream_copy_to_stream($this->resource, $output, $length);
  }

  public function close(): void {
    if (\is_resource($this->resource)) {
      \fclose($this->resource);
    }
  }

  public function __destruct() {
    $this->close();
  }

  private function moveTo(int $offset, int $length): void {
    if ($this->origin + (int) \ftell($this->resource) === $offset) {
      return;
    }

    if ($this->reopen !== null) {
      $this->close();
      $this->resource = ($this->reopen)($offset, $length);
      $this->origin = $offset - (int) \ftell($this->resource);

      return;
    }

    @\fseek($this->resource, $offset);
    $remaining = $offset - (int) \ftell($this->resource);

    if ($remaining < 0) {
      throw new RuntimeException('The stream cannot move back to an earlier offset');
    }

    while ($remaining > 0) {
      $skipped = \fread($this->resource, \min(self::CHUNK_SIZE, $remaining));

      if ($skipped === false || $skipped === '') {
        return;
      }

      $remaining -= \strlen($skipped);
    }
  }
}
