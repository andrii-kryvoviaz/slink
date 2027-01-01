<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

final readonly class Input {
  private const int PIXELS = 8192 * 4352;
  private const int RATE = 20 * 1024 * 1024;
  private const int TIMEOUT = 60;

  /**
   * @param list<string> $options
   */
  private function __construct(
    private string $path,
    private array $options,
  ) {
  }

  public static function of(string $path): self {
    return new self($path, [
      '-protocol_whitelist', 'file',
      '-format_whitelist', \implode(',', Container::demuxers()),
    ]);
  }

  public function at(float $seconds): self {
    return $this->with('-ss', \sprintf('%.3F', $seconds));
  }

  public function decoded(): self {
    return $this->with('-max_pixels', (string) self::PIXELS);
  }

  /**
   * @return list<string>
   */
  public function arguments(): array {
    return [...$this->options, '-i', $this->path];
  }

  public function timeout(): int {
    return \max(self::TIMEOUT, \intdiv((int) \filesize($this->path), self::RATE));
  }

  private function with(string $option, string $value): self {
    return new self($this->path, [...$this->options, $option, $value]);
  }
}
