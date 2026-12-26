<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service\Metadata;

use RuntimeException;

final class BinaryFile {
  private const int BLOCK = 65536;

  /**
   * @param resource $handle
   */
  private function __construct(private $handle) {
  }

  public static function read(string $path): self {
    return self::open($path, 'rb');
  }

  public static function create(string $path): self {
    return self::open($path, 'w+b');
  }

  private static function open(string $path, string $mode): self {
    $handle = @\fopen($path, $mode);

    if ($handle === false) {
      throw new RuntimeException('Failed to open the file.');
    }

    return new self($handle);
  }

  public function size(): int {
    return \fstat($this->handle)['size'] ?? 0;
  }

  public function position(): int {
    return (int) \ftell($this->handle);
  }

  public function remaining(): int {
    return $this->size() - $this->position();
  }

  public function seek(int $position): void {
    if (\fseek($this->handle, $position) !== 0) {
      throw new RuntimeException('Failed to seek.');
    }
  }

  public function skip(int $length): void {
    $this->seek($this->position() + $length);
  }

  public function bytes(int $length): string {
    if ($length === 0) {
      return '';
    }

    $bytes = $length > 0 ? \fread($this->handle, $length) : false;

    if ($bytes === false || \strlen($bytes) !== $length) {
      throw new RuntimeException('Unexpected end of file.');
    }

    return $bytes;
  }

  public function bigEndian(int $length): int {
    $value = 0;

    foreach (\str_split($this->bytes($length)) as $byte) {
      $value = ($value << 8) | \ord($byte);
    }

    return $value;
  }

  public function littleEndian(int $length): int {
    $value = 0;

    foreach (\str_split(\strrev($this->bytes($length))) as $byte) {
      $value = ($value << 8) | \ord($byte);
    }

    return $value;
  }

  public function write(string $bytes): void {
    if (\fwrite($this->handle, $bytes) !== \strlen($bytes)) {
      throw new RuntimeException('Failed to write.');
    }
  }

  public function copyTo(self $target, int $length): void {
    if (\stream_copy_to_stream($this->handle, $target->handle, $length) !== $length) {
      throw new RuntimeException('Unexpected end of file.');
    }
  }

  /**
   * @return iterable<string>
   */
  public function blocks(int $length): iterable {
    for (; $length > 0; $length -= self::BLOCK) {
      yield $this->bytes(\min($length, self::BLOCK));
    }
  }

  public function blank(int $offset, int $length): void {
    $this->seek($offset);

    for (; $length > 0; $length -= self::BLOCK) {
      $this->write(\str_repeat("\0", \min($length, self::BLOCK)));
    }
  }
}
