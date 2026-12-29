<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

final readonly class ByteRange {
  private const string PATTERN = '/^bytes=(\d*)-(\d*)$/iD';

  private const int PROBE_LENGTH = 2;

  private function __construct(
    public int $start,
    public int $length,
    public int $size,
    public bool $partial,
  ) {
  }

  public static function fromHeader(?string $header, int $size): ?self {
    if (!\preg_match(self::PATTERN, \trim($header ?? ''), $matches)) {
      return self::full($size);
    }

    [, $first, $last] = $matches;

    if ($first !== '') {
      return self::from((int) $first, $last, $size);
    }

    if ($last !== '') {
      return self::suffix((int) $last, $size);
    }

    return self::full($size);
  }

  public function contentRange(): string {
    return \sprintf('bytes %d-%d/%d', $this->start, $this->end(), $this->size);
  }

  public function header(): string {
    return \sprintf('bytes=%d-%d', $this->start, $this->end());
  }

  public function limit(int $length): self {
    if (!$this->partial) {
      return $this;
    }

    return new self($this->start, \min($this->length, $length), $this->size, true);
  }

  public function countsAsView(): bool {
    if (!$this->partial) {
      return true;
    }

    return $this->start === 0 && $this->length > self::PROBE_LENGTH;
  }

  private function end(): int {
    return $this->start + $this->length - 1;
  }

  private static function full(int $size): self {
    return new self(0, $size, $size, false);
  }

  private static function from(int $start, string $last, int $size): ?self {
    $end = $size - 1;

    if ($last !== '') {
      if ((int) $last < $start) {
        return self::full($size);
      }

      $end = \min((int) $last, $end);
    }

    if ($start >= $size) {
      return null;
    }

    return new self($start, $end - $start + 1, $size, true);
  }

  private static function suffix(int $length, int $size): ?self {
    $length = \min($length, $size);

    if ($length === 0) {
      return null;
    }

    return new self($size - $length, $length, $size, true);
  }
}
