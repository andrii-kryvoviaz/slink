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
   * @param (Closure(int): resource)|null $reopen
   */
  public function __construct(
    private mixed $resource,
    private readonly int $size,
    private readonly ?Closure $reopen = null,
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

  /**
   * @param resource $output
   */
  public function copyTo(mixed $output, int $offset, int $length): int {
    if ($length <= 0) {
      return 0;
    }

    $this->moveTo($offset);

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

  private function moveTo(int $offset): void {
    if ($this->origin + (int) \ftell($this->resource) === $offset) {
      return;
    }

    if ($this->reopen !== null) {
      $this->close();
      $this->resource = ($this->reopen)($offset);
      $this->origin = $offset;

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
